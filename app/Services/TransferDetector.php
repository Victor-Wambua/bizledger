<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Links opposite-signed, equal-amount transactions in different own accounts within a small
 * window as an inter-account transfer (excluded from income/expense).
 */
class TransferDetector
{
    public const WINDOW_DAYS = 3;

    public function __construct(private AuditService $audit) {}

    public function transferCategory(): Category
    {
        return Category::firstOrCreate(['name' => 'Transfer'], ['kind' => 'transfer', 'is_system' => true]);
    }

    /** Auto-link transfers involving rows of a batch (or all unlinked when null). Returns pairs linked. In-memory bucket match: O(n). */
    public function detect(?int $batchId = null): int
    {
        $cat = $this->transferCategory();
        $cols = ['id', 'business_id', 'account_id', 'posted_on', 'amount_minor'];
        $base = fn () => Transaction::whereNull('transfer_group')->where('kind', '!=', 'reversal')->whereNull('reverses_id')->toBase();
        // lightweight rows (not models): 10k+ rows must fit in the default PHP memory limit
        $anchors = $base()->when($batchId, fn ($x) => $x->where('import_batch_id', $batchId))->orderBy('posted_on')->orderBy('id')->get($cols);
        if ($anchors->isEmpty()) {
            return 0;
        }
        $day = 86400;
        $min = date('Y-m-d', strtotime($anchors->min('posted_on')) - self::WINDOW_DAYS * $day);
        $max = date('Y-m-d', strtotime($anchors->max('posted_on')) + self::WINDOW_DAYS * $day);
        $bucket = [];
        foreach ($base()->whereBetween('posted_on', [$min, $max])->orderBy('posted_on')->orderBy('id')->get($cols) as $p) {
            $p->ts = strtotime($p->posted_on);
            $bucket[$p->amount_minor][] = $p;
        }
        $used = [];
        $linked = 0;
        foreach ($anchors as $a) {
            if (isset($used[$a->id])) {
                continue;
            }
            $ts = strtotime($a->posted_on);
            $best = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($bucket[-$a->amount_minor] ?? [] as $c) {
                if (isset($used[$c->id]) || $c->id === $a->id || $c->account_id === $a->account_id) {
                    continue;
                }
                $diff = (int) round(abs($c->ts - $ts) / $day);
                if ($diff <= self::WINDOW_DAYS && $diff < $bestDiff) {
                    $best = $c;
                    $bestDiff = $diff;
                }
            }
            if ($best) {
                $used[$a->id] = $used[$best->id] = true;
                $this->linkRows([(int) $a->id, (int) $best->id], (int) $a->business_id, $cat);
                $linked++;
            }
        }
        if ($linked) {
            $this->audit->record('transfer.auto_linked', null, null, ['pairs' => $linked]);
        }

        return $linked;
    }

    private function linkRows(array $ids, int $businessId, Category $cat): void
    {
        $group = 'tf-'.substr(sha1($ids[0].'-'.$ids[1]), 0, 12);
        DB::table('transactions')->whereIn('id', $ids)->where('business_id', $businessId)->update(['transfer_group' => $group, 'category_id' => $cat->id, 'category_source' => 'rule', 'recon_state' => 'matched']);
    }

    public function link(Transaction $a, Transaction $b, ?Category $cat = null, bool $manual = false, bool $audit = true): string
    {
        $cat ??= $this->transferCategory();
        $group = 'tf-'.substr(sha1($a->id.'-'.$b->id), 0, 12);
        foreach ([$a, $b] as $t) {
            DB::table('transactions')->where('id', $t->id)->where('business_id', $t->business_id)->update(['transfer_group' => $group, 'category_id' => $cat->id, 'category_source' => $manual ? 'user' : 'rule', 'recon_state' => 'matched']);
        }
        if ($audit) {
            $this->audit->record('transfer.linked', $a, null, ['pair' => [$a->id, $b->id], 'group' => $group, 'manual' => $manual]);
        }

        return $group;
    }
}
