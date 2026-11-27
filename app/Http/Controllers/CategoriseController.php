<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;
use App\Services\AuditService;
use App\Services\Categoriser;
use App\Services\PeriodService;
use Illuminate\Http\Request;

class CategoriseController extends Controller
{
    public function index(Request $r, Categoriser $cat)
    {
        $q = Transaction::with('account')->whereNull('category_id')->whereNull('reverses_id')->where('kind', '!=', 'reversal')->whereNull('transfer_group');
        $total = (clone $q)->count();
        $skip = (int) $r->query('skip', 0);
        $t = (clone $q)->orderBy('posted_on')->orderBy('id')->skip($skip)->first();
        $cats = Category::where('kind', '!=', 'transfer')->orderBy('name')->get();
        $sug = null;
        $top = collect();
        if ($t) {
            $s = $cat->suggest($t);
            $sug = $s;
            $kind = $t->amount_minor > 0 ? 'income' : 'expense';
            $top = $cats->where('kind', $kind)->take(4);
        }

        return view('categorise', ['t' => $t, 'total' => $total, 'skip' => $skip, 'cats' => $cats, 'sug' => $sug, 'top' => $top]);
    }

    public function applyRules(Categoriser $cat, PeriodService $periods, AuditService $audit)
    {
        $this->can('transactions.categorise');
        $rules = $cat->loadRules();
        $n = 0;
        foreach (Transaction::whereNull('category_id')->whereNull('transfer_group')->where('kind', '!=', 'reversal')->get() as $t) {
            if ($periods->isClosed($t->posted_on)) {
                continue;
            }
            if ($m = $cat->match($t->description, $rules)) {
                $t->update(['category_id' => $m['category_id'], 'category_source' => 'rule']);
                $n++;
            }
        }
        $audit->record('rules.applied', null, null, ['categorised' => $n]);

        return back()->with('ok', "Rules categorised {$n} transactions.");
    }
}
