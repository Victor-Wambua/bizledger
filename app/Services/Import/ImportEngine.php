<?php

namespace App\Services\Import;

use App\Exceptions\ForbiddenAction;
use App\Models\Account;
use App\Models\ImportBatch;
use App\Models\ImportProfile;
use App\Models\Transaction;
use App\Services\AuditService;
use App\Services\Categoriser;
use App\Services\PeriodService;
use App\Services\TransferDetector;
use App\Services\TransactionService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use App\Exceptions\DomainError;

class ImportEngine
{
    public function __construct(private AuditService $audit, private PeriodService $periods, private Categoriser $cat, private TransferDetector $transfers, private CurrentBusiness $cur) {}

    /**
     * Inspect a file: detect preset, locate header row, return a preview of parsed rows.
     *
     * @return array{rows:array,header_index:int,headers:array,format_key:?string,mapping:?array,preview:array,problems:array,missing:array}
     */
    public function inspect(string $path, string $name, ?array $mapping = null, ?string $formatKey = null): array
    {
        $rows = FileReader::read($path, $name);
        [$hi, $headers, $detected] = $this->locateHeader($rows, $mapping, $formatKey);
        $key = $formatKey ?? $detected;
        $mapping ??= $key ? StatementFormats::mapping($key) : null;
        $out = ['rows' => $rows, 'header_index' => $hi, 'headers' => $headers, 'format_key' => $key, 'mapping' => $mapping, 'preview' => [], 'problems' => [], 'missing' => []];
        if ($mapping) {
            $parser = new RowParser($mapping, $headers);
            $out['missing'] = $parser->missingColumns();
            if (! $out['missing']) {
                foreach (array_slice($rows, $hi + 1, 8, true) as $i => $r) {
                    try {
                        $out['preview'][] = $parser->parse($r) ?? ['skipped' => true, 'line' => $i + 1];
                    } catch (RowError $e) {
                        $out['problems'][] = ['line' => $i + 1, 'reason' => $e->getMessage()];
                    }
                }
            }
        }

        return $out;
    }

    private function locateHeader(array $rows, ?array $mapping, ?string $key): array
    {
        $limit = min(count($rows), 20);
        for ($i = 0; $i < $limit; $i++) {
            $d = StatementFormats::detect($rows[$i]);
            if ($key === null && $mapping === null && $d) {
                return [$i, $rows[$i], $d];
            }
            if ($key !== null || $mapping !== null) {
                $m = $mapping ?? StatementFormats::mapping($key);
                if ((new RowParser($m, $rows[$i]))->missingColumns() === []) {
                    return [$i, $rows[$i], $d];
                }
            }
        }

        return [0, $rows[0] ?? [], null];
    }

    public function import(Account $account, string $path, string $originalName, ?string $formatKey = null, ?array $mapping = null, ?ImportProfile $profile = null, string $origin = 'user-submitted'): ImportBatch
    {
        if (! $this->cur->can('import.run')) {
            throw new ForbiddenAction('Your role cannot import statements.');
        }
        $hash = hash_file('sha256', $path);
        if (ImportBatch::where('file_hash', $hash)->exists()) {
            throw new DuplicateFileException('This exact file has already been imported for this business. Nothing was added.');
        }
        $info = $this->inspect($path, $originalName, $mapping, $formatKey);
        if (! $info['mapping']) {
            throw new DomainError('Could not recognise this statement layout. Choose a mapping profile or map the columns manually.');
        }
        if ($info['missing']) {
            throw new DomainError('Mapped columns not found in file: '.implode(', ', $info['missing']));
        }

        $parser = new RowParser($info['mapping'], $info['headers']);
        $rules = $this->cat->loadRules();
        $closed = $this->periods->closedMonths();
        $parsed = [];
        $problems = [];
        $dupes = 0;
        $ord = [];
        foreach (array_slice($info['rows'], $info['header_index'] + 1, null, true) as $i => $r) {
            try {
                $p = $parser->parse($r);
            } catch (RowError $e) {
                $problems[] = ['line' => $i + 1, 'reason' => $e->getMessage()];

                continue;
            }
            if ($p === null) {
                continue;
            }
            if (isset($closed[substr($p['date'], 0, 7)])) {
                $problems[] = ['line' => $i + 1, 'reason' => 'Period '.substr($p['date'], 0, 7).' is closed; row not imported'];

                continue;
            }
            $base = implode('|', [$p['date'], $p['amount_minor'], mb_strtolower($p['description']), $p['reference']]);
            $ord[$base] = ($ord[$base] ?? 0) + 1;
            $p['fingerprint'] = TransactionService::fingerprint($account->id, $p['date'], $p['amount_minor'], $p['description'], $p['reference'], $ord[$base]);
            $p['line'] = $i + 1;
            $p['raw'] = array_combine(array_map(fn ($h, $k) => $h !== '' ? $h : "col{$k}", $info['headers'], array_keys($info['headers'])), array_pad(array_slice($r, 0, count($info['headers'])), count($info['headers']), ''));
            $parsed[] = $p;
        }

        return DB::transaction(function () use ($account, $originalName, $hash, $info, $parsed, $problems, $rules, $profile, $origin) {
            $batch = ImportBatch::create([
                'account_id' => $account->id, 'profile_id' => $profile?->id, 'filename' => $originalName, 'file_hash' => $hash,
                'format_key' => $info['format_key'] ?? 'custom', 'origin' => $origin, 'rows_total' => count($parsed) + count($problems),
                'created_by' => $this->cur->user()?->id,
            ]);
            $existing = [];
            if ($parsed) {
                $dates = array_column($parsed, 'date');
                Transaction::where('account_id', $account->id)->whereBetween('posted_on', [min($dates), max($dates)])->pluck('fingerprint')
                    ->each(function ($f) use (&$existing) {
                        $existing[$f] = true;
                    });
            }
            $now = now()->toDateTimeString();
            $bid = $this->cur->id();
            $uid = $this->cur->user()?->id;
            $batchRows = [];
            $dupes = 0;
            $inserted = [];
            foreach ($parsed as $p) {
                if (isset($existing[$p['fingerprint']])) {
                    $dupes++;
                    $problems[] = ['line' => $p['line'], 'reason' => 'Duplicate of an already imported row; skipped', 'duplicate' => true];

                    continue;
                }
                $existing[$p['fingerprint']] = true;
                $m = $this->cat->match($p['description'], $rules);
                $batchRows[] = [
                    'business_id' => $bid, 'account_id' => $account->id, 'import_batch_id' => $batch->id, 'posted_on' => $p['date'],
                    'posted_time' => $p['time'], 'description' => mb_substr($p['description'], 0, 255), 'reference' => $p['reference'],
                    'amount_minor' => $p['amount_minor'], 'currency' => $account->currency, 'kind' => 'import',
                    'category_id' => $m['category_id'] ?? null, 'category_source' => $m ? 'rule' : null,
                    'recon_state' => 'unmatched', 'fingerprint' => $p['fingerprint'], 'origin' => $batch->origin,
                    'raw' => json_encode($p['raw']), 'created_by' => $uid, 'created_at' => $now, 'updated_at' => $now,
                ];
                if ($m) {
                    $inserted['rule'][$m['id']] = ($inserted['rule'][$m['id']] ?? 0) + 1;
                }
            }
            foreach (array_chunk($batchRows, 400) as $chunk) {
                DB::table('transactions')->insert($chunk);
            }
            foreach ($inserted['rule'] ?? [] as $rid => $n) {
                DB::table('categorisation_rules')->where('id', $rid)->where('business_id', $bid)->increment('hits', $n);
            }
            $batch->update(['rows_new' => count($batchRows), 'rows_duplicate' => $dupes, 'rows_failed' => count(array_filter($problems, fn ($p) => empty($p['duplicate']))), 'problems' => array_slice($problems, 0, 200)]);
            $linked = $batchRows ? $this->transfers->detect($batch->id) : 0;
            $this->audit->record('import.completed', $batch, null, ['file' => $originalName, 'new' => count($batchRows), 'duplicates' => $dupes, 'failed' => $batch->rows_failed, 'transfers_linked' => $linked]);

            return $batch->fresh();
        });
    }
}
