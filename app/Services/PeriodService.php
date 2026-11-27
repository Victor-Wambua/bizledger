<?php

namespace App\Services;

use App\Exceptions\ForbiddenAction;
use App\Exceptions\PeriodLockedException;
use App\Models\ApprovalRequest;
use App\Models\PeriodLock;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Carbon;

class PeriodService
{
    public function __construct(private AuditService $audit, private CurrentBusiness $cur) {}

    public static function monthOf(string|\DateTimeInterface $date): string
    {
        return Carbon::parse($date)->format('Y-m');
    }

    public function isClosed(string|\DateTimeInterface $date): bool
    {
        return PeriodLock::where('month', self::monthOf($date))->where('status', 'closed')->exists();
    }

    /** @return array<string,true> closed months for fast bulk checks */
    public function closedMonths(): array
    {
        return PeriodLock::where('status', 'closed')->pluck('month')->flip()->map(fn () => true)->all();
    }

    public function assertOpen(string|\DateTimeInterface $date): void
    {
        if ($this->isClosed($date)) {
            throw new PeriodLockedException(self::monthOf($date));
        }
    }

    public function lock(string $month): PeriodLock
    {
        $this->must('periods.lock');
        $lock = PeriodLock::firstOrNew(['month' => $month]);
        $before = $lock->exists ? ['status' => $lock->status] : null;
        $lock->fill(['status' => 'closed', 'closed_by' => $this->cur->user()?->id, 'closed_at' => now()])->save();
        $this->audit->record('period.locked', $lock, $before, ['status' => 'closed', 'month' => $month]);

        return $lock;
    }

    /** Anyone with periods.reopen.request files a request; only an owner may approve it. */
    public function requestReopen(string $month, string $reason): ApprovalRequest
    {
        $this->must('periods.reopen.request');
        $this->requireReason($reason);
        $req = ApprovalRequest::create(['type' => 'period_reopen', 'payload' => ['month' => $month], 'reason' => $reason, 'requested_by' => $this->cur->user()->id]);
        $this->audit->record('period.reopen_requested', $req, null, ['month' => $month], $reason);

        return $req;
    }

    public function decideReopen(ApprovalRequest $req, bool $approve, string $note): ApprovalRequest
    {
        $this->must('periods.reopen.approve');
        $this->requireReason($note);
        abort_unless($req->type === 'period_reopen' && $req->status === 'pending', 422);
        $req->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $this->cur->user()->id, 'decided_at' => now(), 'decision_note' => $note]);
        if ($approve) {
            $lock = PeriodLock::where('month', $req->payload['month'])->firstOrFail();
            $lock->update(['status' => 'reopened', 'reopened_by' => $this->cur->user()->id, 'reopened_at' => now(), 'reopen_reason' => $req->reason.' / '.$note]);
        }
        $this->audit->record($approve ? 'period.reopened' : 'period.reopen_declined', $req, null, ['month' => $req->payload['month']], $note);

        return $req;
    }

    private function must(string $perm): void
    {
        if (! $this->cur->can($perm)) {
            throw new ForbiddenAction("Your role cannot do this ({$perm}).");
        }
    }

    private function requireReason(string $r): void
    {
        if (mb_strlen(trim($r)) < 8) {
            throw new \InvalidArgumentException('A reason of at least 8 characters is required.');
        }
    }
}
