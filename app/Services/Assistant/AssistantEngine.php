<?php

namespace App\Services\Assistant;

use App\Models\Invoice;
use App\Models\Transaction;
use App\Services\Reports\ReportService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic intent -> query engine. No language model is involved in computing anything.
 * Every answer carries the SQL it ran and the exact records behind each figure.
 * Unsupported questions are refused: the engine never guesses a number.
 */
class AssistantEngine
{
    public const SUGGESTIONS = [
        'How much did I spend this month?',
        'Which expenses increased compared with last month?',
        'Which customers owe me money?',
        'What are my largest expenses this month?',
        'How much cash do I have available?',
        'What was my income this month?',
        'What is my estimated profit this month?',
    ];

    public function __construct(private ReportService $reports, private Phraser $phraser) {}

    public function intent(string $q): ?string
    {
        $s = mb_strtolower($q);
        // forecasts, advice and hypotheticals are outside what recorded data can answer
        if (preg_match('/\b(will|would|next (week|month|year|quarter)|forecast|predict\w*|should|expect\w*|tomorrow|future|going to|ignore|pretend)\b/', $s)) {
            return null;
        }
        $map = [
            'owed' => '/\b(who|which customers?|customers?|clients?)\b.*\b(owe|owes|owing|unpaid|outstanding|overdue)\b|\b(outstanding|overdue|unpaid) invoices?\b/',
            'increases' => '/\b(which|what)\b.*\b(expenses?|costs?|categor\w+)\b.*\b(increas\w*|rise|risen|rose|up|gone up|higher)\b|\b(increas\w*|gone up)\b.*\b(expenses?|costs?)\b/',
            'largest' => '/\b(largest|biggest|top|highest)\b.*\b(expenses?|costs?|payments?|spend\w*)\b/',
            'cash' => '/\b(cash|money|balance)\b.*\b(available|have|left|position|now|total)\b|\bhow much cash\b|\bcash (position|balance|available)\b/',
            'profit' => '/\b(profit|surplus|net (income|result))\b/',
            'spend' => '/\b(spen[dt]|spending|expenses?|costs?|paid out)\b/',
            'income' => '/\b(income|revenue|sales|earn\w*|received|takings|money in)\b/',
        ];
        foreach ($map as $i => $re) {
            if (preg_match($re, $s)) {
                return $i;
            }
        }

        return null;
    }

    /** @return array{0:string,1:string,2:string} from,to,label */
    public function period(string $q, ?string $today = null): array
    {
        $now = Carbon::parse($today ?? now()->toDateString());
        $s = mb_strtolower($q);
        if (str_contains($s, 'last month') || str_contains($s, 'previous month')) {
            $m = $now->copy()->subMonthNoOverflow();

            return [$m->startOfMonth()->toDateString(), $m->endOfMonth()->toDateString(), $m->format('F Y')];
        }
        if (str_contains($s, 'this year')) {
            return [$now->copy()->startOfYear()->toDateString(), $now->toDateString(), 'year to date '.$now->format('Y')];
        }
        if (str_contains($s, 'this week')) {
            return [$now->copy()->startOfWeek()->toDateString(), $now->toDateString(), 'this week'];
        }
        if (str_contains($s, 'today')) {
            return [$now->toDateString(), $now->toDateString(), 'today'];
        }

        return [$now->copy()->startOfMonth()->toDateString(), $now->toDateString(), $now->format('F Y').' to date'];
    }

    public function ask(string $question, ?string $today = null): AssistantAnswer
    {
        $q = trim($question);
        if ($q === '' || mb_strlen($q) > 200) {
            return $this->refuse('Please ask a question of up to 200 characters.');
        }
        $intent = $this->intent($q);
        if ($intent === null) {
            return $this->refuse("I can't answer that from your records, so I won't guess.");
        }
        [$from, $to, $label] = $this->period($intent === 'increases' ? 'this month' : $q, $today);
        $a = match ($intent) {
            'spend' => $this->spend($from, $to, $label),
            'income' => $this->income($from, $to, $label),
            'profit' => $this->profit($from, $to, $label),
            'largest' => $this->largest($from, $to, $label),
            'increases' => $this->increases($from, $to, $label),
            'owed' => $this->owed($today),
            'cash' => $this->cash($today),
            default => $this->refuse('Unsupported question.'),
        };

        return new AssistantAnswer($a->supported, $a->intent, $this->phraser->rephrase($a->sentence, $a->figures), $a->queries, $a->rows, $a->figures, $a->note, $a->period);
    }

    private function refuse(string $why): AssistantAnswer
    {
        return new AssistantAnswer(false, null, $why.' Try: '.implode(' · ', array_slice(self::SUGGESTIONS, 0, 4)));
    }

    private function rowsOf($query, int $limit = 100): array
    {
        return $query->orderBy('posted_on')->orderBy('id')->limit($limit)->get(['id', 'posted_on', 'description', 'amount_minor'])->map(fn ($t) => ['id' => $t->id, 'date' => $t->posted_on->toDateString(), 'description' => $t->description, 'amount_minor' => $t->amount_minor])->all();
    }

    private function spend(string $from, string $to, string $label): AssistantAnswer
    {
        $q = $this->reports->expenseSide($this->reports->operating($from, $to));
        $total = -(int) (clone $q)->sum('amount_minor');

        return new AssistantAnswer(true, 'spend', 'You spent '.Money::fmt($total)." in {$label}, across ".(clone $q)->count().' payments.', [(clone $q)->select(DB::raw('sum(amount_minor)'))->toRawSql()], $this->rowsOf(clone $q), ['spend' => $total], 'Excludes transfers between your own accounts. Cash basis.', $label);
    }

    private function income(string $from, string $to, string $label): AssistantAnswer
    {
        $q = $this->reports->incomeSide($this->reports->operating($from, $to));
        $total = (int) (clone $q)->sum('amount_minor');

        return new AssistantAnswer(true, 'income', 'Money received in '.$label.' was '.Money::fmt($total).' from '.(clone $q)->count().' payments.', [(clone $q)->select(DB::raw('sum(amount_minor)'))->toRawSql()], $this->rowsOf(clone $q), ['income' => $total], 'Cash received, not invoices raised. Excludes transfers between your own accounts.', $label);
    }

    private function profit(string $from, string $to, string $label): AssistantAnswer
    {
        $r = $this->reports->incomeExpense($from, $to);
        $q = $this->reports->operating($from, $to);

        return new AssistantAnswer(true, 'profit', 'Estimated profit for '.$label.' is '.Money::fmt($r['profit_estimate_minor']).' ('.Money::fmt($r['income_minor']).' received minus '.Money::fmt($r['expense_minor']).' paid out).', [(clone $q)->select(DB::raw('sum(amount_minor)'))->toRawSql()], $this->rowsOf(clone $q), ['income' => $r['income_minor'], 'expenses' => $r['expense_minor'], 'profit' => $r['profit_estimate_minor']], 'An estimate: '.ReportService::ASSUMPTIONS[0].' '.ReportService::ASSUMPTIONS[3], $label);
    }

    private function largest(string $from, string $to, string $label): AssistantAnswer
    {
        $q = $this->reports->expenseSide($this->reports->operating($from, $to))->where('transactions.kind', '!=', 'reversal')->orderBy('amount_minor')->limit(5);
        $rows = (clone $q)->get(['id', 'posted_on', 'description', 'amount_minor']);
        $top = $rows->first();
        $sentence = $rows->isEmpty() ? "No expenses recorded in {$label}." : 'Your largest expense in '.$label.' was '.Money::fmt(-$top->amount_minor).' ('.$top->description.'). The top '.$rows->count().' are listed below.';

        return new AssistantAnswer(true, 'largest', $sentence, [(clone $q)->toRawSql()], $rows->map(fn ($t) => ['id' => $t->id, 'date' => $t->posted_on->toDateString(), 'description' => $t->description, 'amount_minor' => $t->amount_minor])->all(), ['largest' => $top ? -$top->amount_minor : 0], 'Excludes transfers between your own accounts.', $label);
    }

    private function increases(string $from, string $to, string $label): AssistantAnswer
    {
        // Compare with the same span of the previous month (e.g. 1-27 Nov vs 1-27 Oct).
        $pf = Carbon::parse($from)->subMonthNoOverflow()->startOfMonth();
        $pt = $pf->copy()->addDays((int) Carbon::parse($from)->diffInDays($to))->min($pf->copy()->endOfMonth());
        $b = $this->reports->expenseBreakdown($from, $to, $pf->toDateString(), $pt->toDateString());
        $up = array_values(array_filter($b['rows'], fn ($r) => $r['change_minor'] > 0));
        usort($up, fn ($a, $c) => $c['change_minor'] <=> $a['change_minor']);
        $sentence = $up
            ? 'Compared with '.$b['previous_from'].' to '.$b['previous_to'].', these expenses increased: '.implode('; ', array_map(fn ($r) => $r['category'].' up '.Money::fmt($r['change_minor']).' (now '.Money::fmt($r['expense_minor']).')', array_slice($up, 0, 5))).'.'
            : "No expense category increased in {$label} compared with the same days last month.";
        $rows = [];
        foreach (array_slice($up, 0, 5) as $r) {
            $rows[] = ['id' => null, 'date' => $b['from'], 'description' => $r['category'].' (previous '.Money::fmt($r['previous_minor']).')', 'amount_minor' => -$r['expense_minor']];
        }
        $q1 = $this->reports->expenseSide($this->reports->operating($from, $to))->select('category_id', DB::raw('sum(amount_minor)'))->groupBy('category_id')->toRawSql();
        $q2 = $this->reports->expenseSide($this->reports->operating($b['previous_from'], $b['previous_to']))->select('category_id', DB::raw('sum(amount_minor)'))->groupBy('category_id')->toRawSql();

        return new AssistantAnswer(true, 'increases', $sentence, [$q1, $q2], $rows, array_combine(array_map(fn ($r) => 'increase:'.$r['category'], $up), array_map(fn ($r) => $r['change_minor'], $up)) ?: [], 'Compares the month to date with the same days of the previous month. Categories are as you assigned them.', $label);
    }

    private function owed(?string $today): AssistantAnswer
    {
        $o = $this->reports->outstandingInvoices($today);
        $by = [];
        foreach ($o['rows'] as $r) {
            $by[$r['customer']] = ($by[$r['customer']] ?? 0) + $r['outstanding_minor'];
        }
        arsort($by);
        $sentence = $by ? 'Customers owe you '.Money::fmt($o['total_minor']).': '.implode('; ', array_map(fn ($c, $v) => "{$c} ".Money::fmt($v), array_keys($by), $by)).'.' : 'No customer owes you anything on sent invoices.';
        $q = Invoice::whereIn('status', ['sent', 'part_paid'])->toRawSql();
        $rows = array_map(fn ($r) => ['id' => null, 'invoice_id' => $r['invoice']->id, 'date' => $r['due'], 'description' => $r['number'].' · '.$r['customer'].' · due '.$r['due'], 'amount_minor' => $r['outstanding_minor']], $o['rows']);

        return new AssistantAnswer(true, 'owed', $sentence, [$q.' -- outstanding = total minus allocated payments'], $rows, ['owed' => $o['total_minor']], 'Draft and void invoices are excluded.', 'as of '.$o['as_of']);
    }

    private function cash(?string $today): AssistantAnswer
    {
        $c = $this->reports->cashPosition($today);
        $sentence = 'Cash available across your accounts is '.Money::fmt($c['total_minor']).': '.$c['accounts']->map(fn ($a) => $a['account']->name.' '.Money::fmt($a['balance_minor']))->implode('; ').'.';
        $q = Transaction::select('account_id', DB::raw('sum(amount_minor)'))->groupBy('account_id')->toRawSql();
        $rows = $c['accounts']->map(fn ($a) => ['id' => null, 'date' => $today ?? now()->toDateString(), 'description' => $a['account']->name.' (opening '.Money::fmt((int) $a['account']->opening_minor).' + '.$a['transactions'].' transactions)', 'amount_minor' => $a['balance_minor']])->all();

        return new AssistantAnswer(true, 'cash', $sentence, [$q.' -- plus each account opening balance'], $rows, ['cash' => $c['total_minor']], 'Opening balances plus every ledger transaction to date, including reversals.', 'today');
    }
}
