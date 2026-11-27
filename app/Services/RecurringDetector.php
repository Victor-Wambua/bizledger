<?php

namespace App\Services;

use App\Models\Transaction;
use Illuminate\Support\Collection;

/** Finds recurring payments: >=3 occurrences, similar amount (+-10%), regular interval (weekly/fortnightly/monthly +-4 days). */
class RecurringDetector
{
    private const CADENCES = ['weekly' => 7, 'fortnightly' => 14, 'monthly' => 30];

    /** @return Collection<int,array> */
    public function detect(): Collection
    {
        $rows = Transaction::whereNull('transfer_group')->where('kind', '!=', 'reversal')->whereNull('reverses_id')
            ->orderBy('posted_on')->get(['id', 'account_id', 'posted_on', 'description', 'amount_minor']);
        $groups = [];
        foreach ($rows as $t) {
            $sig = Categoriser::signature($t->description) ?: mb_strtolower($t->description);
            $groups[$t->account_id.'|'.($t->amount_minor < 0 ? 'out' : 'in').'|'.$sig][] = $t;
        }
        $out = collect();
        foreach ($groups as $key => $list) {
            if (count($list) < 3) {
                continue;
            }
            // cluster by amount within 10% of median
            $amounts = array_map(fn ($t) => abs($t->amount_minor), $list);
            sort($amounts);
            $median = $amounts[intdiv(count($amounts), 2)];
            $list = array_values(array_filter($list, fn ($t) => abs(abs($t->amount_minor) - $median) <= $median * 0.10));
            if (count($list) < 3) {
                continue;
            }
            $gaps = [];
            for ($i = 1; $i < count($list); $i++) {
                $gaps[] = $list[$i - 1]->posted_on->diffInDays($list[$i]->posted_on);
            }
            $avg = array_sum($gaps) / count($gaps);
            foreach (self::CADENCES as $name => $days) {
                $ok = count(array_filter($gaps, fn ($g) => abs($g - $days) <= 4));
                if ($ok >= max(2, (int) ceil(count($gaps) * 0.7))) {
                    [, $dir, $sig] = explode('|', $key, 3);
                    $last = end($list);
                    $out->push([
                        'label' => $sig, 'cadence' => $name, 'direction' => $dir, 'count' => count($list),
                        'typical_minor' => $median * ($dir === 'out' ? -1 : 1), 'last_date' => $last->posted_on->toDateString(),
                        'next_expected' => $last->posted_on->copy()->addDays($days)->toDateString(), 'transaction_ids' => array_map(fn ($t) => $t->id, $list),
                    ]);
                    break;
                }
            }
        }

        return $out->sortBy('label')->values();
    }
}
