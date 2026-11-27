<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainError;
use App\Models\Account;
use App\Models\ImportBatch;
use App\Models\ImportProfile;
use App\Services\Import\ImportEngine;
use App\Services\Import\StatementFormats;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    public function index()
    {
        return view('import.index', ['accounts' => Account::all(), 'batches' => ImportBatch::with('account')->latest()->limit(15)->get(), 'presets' => StatementFormats::PRESETS, 'profiles' => ImportProfile::whereNotNull('business_id')->get()]);
    }

    public function sample(string $key)
    {
        $files = ['mpesa_csv' => 'mpesa-style-statement.csv', 'bank_debit_credit_csv' => 'bank-debit-credit.csv', 'bank_signed_xlsx' => 'bank-signed-amount.csv'];
        abort_unless(isset($files[$key]), 404);

        return response()->download(resource_path('samples/'.$files[$key]));
    }

    public function preview(Request $r, ImportEngine $engine)
    {
        $this->can('import.run');
        $r->validate(['file' => 'required|file|max:10240|mimes:csv,txt,xlsx', 'account_id' => 'required|integer']);
        $f = $r->file('file');
        $tmp = 'imports/'.Str::uuid().'.'.($f->getClientOriginalExtension() ?: 'csv');
        Storage::disk('private')->putFileAs('imports', $f, basename($tmp));
        $path = Storage::disk('private')->path($tmp);
        /** @var array<string,mixed>|null $mapping */
        $mapping = $r->filled('profile_id') ? ImportProfile::findOrFail($r->input('profile_id'))->mapping : null;
        $key = $r->filled('format_key') && isset(StatementFormats::PRESETS[$r->input('format_key')]) ? $r->input('format_key') : null;
        $info = $engine->inspect($path, $f->getClientOriginalName(), $mapping, $key);
        $r->session()->put('import', ['tmp' => $tmp, 'name' => $f->getClientOriginalName(), 'account_id' => (int) $r->input('account_id'), 'format_key' => $info['format_key'], 'profile_id' => $r->input('profile_id')]);

        return view('import.preview', ['info' => $info, 'account' => Account::findOrFail($r->input('account_id')), 'name' => $f->getClientOriginalName(), 'presets' => StatementFormats::PRESETS]);
    }

    public function run(Request $r, ImportEngine $engine)
    {
        $s = $r->session()->get('import');
        abort_unless($s, 422, 'Start by choosing a file.');
        $path = Storage::disk('private')->path($s['tmp']);
        $mapping = null;
        if ($r->filled('map')) { // manual column mapping from the preview step
            $m = $r->input('map');
            $mapping = $this->buildMapping($m);
        }
        $profile = $s['profile_id'] ? ImportProfile::find($s['profile_id']) : null;
        $key = $r->input('format_key', $s['format_key']);
        try {
            $batch = $engine->import(Account::findOrFail($s['account_id']), $path, $s['name'], $mapping ? null : ($key ?: null), $mapping ?? $profile?->mapping, $profile);
        } catch (DomainError|\InvalidArgumentException $e) {
            // The preview URL is POST-only, so go back to the import page (not back()).
            return redirect()->route('import', app(CurrentBusiness::class)->business())->with('error', $e->getMessage());
        } finally {
            Storage::disk('private')->delete($s['tmp']);
            $r->session()->forget('import');
        }

        return redirect()->route('import.batch', [app(CurrentBusiness::class)->business(), $batch])->with('ok', 'Import finished.');
    }

    private function buildMapping(array $m): array
    {
        $amount = match ($m['amount_mode'] ?? 'signed') {
            'debit_credit' => ['mode' => 'debit_credit', 'debit' => $m['debit'] ?? '', 'credit' => $m['credit'] ?? ''],
            'in_out' => ['mode' => 'in_out', 'in' => $m['credit'] ?? '', 'out' => $m['debit'] ?? ''],
            default => ['mode' => 'signed', 'column' => $m['amount'] ?? ''],
        };

        return ['date' => ['column' => $m['date'] ?? '', 'formats' => array_values(array_filter(array_map('trim', explode(',', $m['date_formats'] ?? 'Y-m-d,d/m/Y'))))], 'description' => $m['description'] ?? '', 'reference' => $m['reference'] ?? null, 'amount' => $amount];
    }

    public function batch($business, ImportBatch $batch)
    {
        return view('import.batch', ['batch' => $batch->load('account')]);
    }

    public function saveProfile(Request $r)
    {
        $this->can('import.run');
        $d = $r->validate(['name' => 'required|string|max:80', 'map' => 'required|array']);
        ImportProfile::create(['name' => $d['name'], 'format_key' => 'custom', 'mapping' => $this->buildMapping($d['map'])]);

        return back()->with('ok', 'Mapping profile saved.');
    }
}
