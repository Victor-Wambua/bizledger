<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\ReconciliationMatch;
use App\Models\Transaction;
use App\Support\Money;
use App\Tenancy\CurrentBusiness;

class ApprovalsController extends Controller
{
    public function index(CurrentBusiness $cur)
    {
        $this->can('reconcile.propose');
        $canDecide = fn (ApprovalRequest $a) => match ($a->type) {
            'match' => $cur->can('approvals.decide.match'),
            'period_reopen' => $cur->can('periods.reopen.approve'),
            'correction' => $cur->can('approvals.decide.correction'),
            default => false,
        };
        $pending = ApprovalRequest::with('requester')->where('status', 'pending')->orderBy('id')->get();
        $decided = ApprovalRequest::with('requester')->where('status', '!=', 'pending')->latest('decided_at')->limit(20)->get();
        $detail = function (ApprovalRequest $a): string {
            return match ($a->type) {
                'match' => (function () use ($a) {
                    $m = ReconciliationMatch::with('transaction')->find($a->payload['match_id']);

                    return $m ? 'Match: "'.$m->transaction->description.'" ('.Money::fmt($m->transaction->amount_minor).') to '.$m->target_type.' #'.$m->target_id.', score '.$m->score : 'Match (record gone)';
                })(),
                'period_reopen' => 'Reopen '.$a->payload['month'],
                'correction' => (function () use ($a) {
                    $t = Transaction::find($a->payload['transaction_id']);
                    $new = $a->payload['changes']['amount_minor'] ?? $t?->amount_minor;

                    return $t ? 'Correct "'.$t->description.'" from '.Money::fmt($t->amount_minor).' to '.Money::fmt((int) $new) : 'Correction (record gone)';
                })(),
                default => $a->type,
            };
        };

        return view('approvals', ['pending' => $pending, 'decided' => $decided, 'canDecide' => $canDecide, 'detail' => $detail, 'threshold' => config('approvals.correction_threshold_minor')]);
    }
}
