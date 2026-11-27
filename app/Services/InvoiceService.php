<?php

namespace App\Services;

use App\Exceptions\ForbiddenAction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAllocation;
use App\Models\Transaction;
use App\Tenancy\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(private AuditService $audit, private PeriodService $periods, private CurrentBusiness $cur) {}

    /** @param array<int,array{description:string,quantity?:int,unit_minor:int}> $items */
    public function create(Customer|string $customer, string $issue, string $due, array $items, ?string $notes = null): Invoice
    {
        $this->must('invoices.manage');
        if ($due < $issue) {
            throw new InvalidArgumentException('Due date cannot be before the issue date.');
        }
        if (! $items) {
            throw new InvalidArgumentException('Add at least one line item.');
        }
        $total = 0;
        foreach ($items as $it) {
            if (trim($it['description'] ?? '') === '' || ($it['unit_minor'] ?? 0) <= 0 || ($it['quantity'] ?? 1) < 1) {
                throw new InvalidArgumentException('Each line needs a description, quantity of 1 or more and an amount above zero.');
            }
            $total += ($it['quantity'] ?? 1) * $it['unit_minor'];
        }

        return DB::transaction(function () use ($customer, $issue, $due, $items, $notes, $total) {
            if (is_string($customer)) {
                $customer = Customer::firstOrCreate(['name' => trim($customer)]);
            }
            $n = (int) DB::table('invoices')->where('business_id', $this->cur->id())->count() + 1001;
            while (Invoice::where('number', "INV-{$n}")->exists()) {
                $n++;
            }
            $inv = Invoice::create([
                'customer_id' => $customer->id, 'number' => "INV-{$n}", 'issue_date' => $issue, 'due_date' => $due, 'status' => 'draft',
                'total_minor' => $total, 'currency' => $this->cur->business()->currency, 'notes' => $notes, 'created_by' => $this->cur->user()?->id,
            ]);
            foreach ($items as $it) {
                $inv->items()->create(['description' => $it['description'], 'quantity' => $it['quantity'] ?? 1, 'unit_minor' => $it['unit_minor']]);
            }
            $this->audit->record('invoice.created', $inv, null, ['number' => $inv->number, 'total_minor' => $total]);

            return $inv;
        });
    }

    public function send(Invoice $inv): Invoice
    {
        $this->must('invoices.manage');
        if ($inv->status !== 'draft') {
            throw new InvalidArgumentException('Only draft invoices can be sent.');
        }
        $inv->update(['status' => 'sent', 'sent_at' => now()]);
        $this->audit->record('invoice.sent', $inv, ['status' => 'draft'], ['status' => 'sent']);

        return $inv;
    }

    /** Sent invoices are never edited; void with reason and issue a replacement. */
    public function void(Invoice $inv, string $reason): Invoice
    {
        $this->must('invoices.manage');
        if (mb_strlen(trim($reason)) < 8) {
            throw new InvalidArgumentException('A reason of at least 8 characters is required.');
        }
        if ($inv->status === 'void') {
            throw new InvalidArgumentException('Invoice is already void.');
        }
        if ($inv->paidMinor() !== 0) {
            throw new InvalidArgumentException('This invoice has payments allocated. Undo the matches first.');
        }
        $before = ['status' => $inv->status];
        $inv->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => $reason]);
        $this->audit->record('invoice.voided', $inv, $before, ['status' => 'void'], $reason);

        return $inv;
    }

    public function allocate(Transaction $t, Invoice $inv, int $amountMinor, ?string $reason = null): PaymentAllocation
    {
        if ($t->amount_minor <= 0) {
            throw new InvalidArgumentException('Only money-in transactions can pay an invoice.');
        }
        if (! in_array($inv->status, ['sent', 'part_paid'], true)) {
            throw new InvalidArgumentException('Invoice is not open for payment.');
        }
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Allocation must be above zero.');
        }
        $this->periods->assertOpen($t->posted_on);
        $allocated = (int) PaymentAllocation::where('transaction_id', $t->id)->sum('amount_minor');
        if ($amountMinor > $t->amount_minor - $allocated) {
            throw new InvalidArgumentException('Allocation exceeds the unallocated part of the payment.');
        }
        if ($amountMinor > $inv->outstandingMinor()) {
            throw new InvalidArgumentException('Allocation exceeds the invoice outstanding amount.');
        }

        return DB::transaction(function () use ($t, $inv, $amountMinor, $reason) {
            $a = PaymentAllocation::create(['transaction_id' => $t->id, 'invoice_id' => $inv->id, 'amount_minor' => $amountMinor, 'reason' => $reason, 'created_by' => $this->cur->user()?->id]);
            $before = ['status' => $inv->status];
            $this->refreshStatus($inv);
            $this->audit->record('invoice.payment_allocated', $inv, $before, ['status' => $inv->status, 'transaction_id' => $t->id, 'amount_minor' => $amountMinor]);

            return $a;
        });
    }

    /** Reverse every allocation of transaction $t (to the invoice, if given) with negative rows. */
    public function unallocate(Transaction $t, ?Invoice $only = null, string $reason = 'Match undone'): int
    {
        $this->periods->assertOpen($t->posted_on);
        $n = 0;
        $rows = PaymentAllocation::where('transaction_id', $t->id)->get();
        $byInv = $rows->groupBy('invoice_id');
        foreach ($byInv as $invId => $set) {
            if ($only && $only->id !== (int) $invId) {
                continue;
            }
            $net = $set->sum('amount_minor');
            if ($net > 0) {
                PaymentAllocation::create(['transaction_id' => $t->id, 'invoice_id' => $invId, 'amount_minor' => -$net, 'reverses_id' => $set->first()->id, 'reason' => $reason, 'created_by' => $this->cur->user()?->id]);
                $inv = Invoice::find($invId);
                $before = ['status' => $inv->status];
                $this->refreshStatus($inv);
                $this->audit->record('invoice.payment_unallocated', $inv, $before, ['status' => $inv->status, 'amount_minor' => -$net], $reason);
                $n++;
            }
        }

        return $n;
    }

    public function refreshStatus(Invoice $inv): void
    {
        if (in_array($inv->status, ['void', 'draft'], true)) {
            return;
        }
        $paid = $inv->paidMinor();
        $new = $paid <= 0 ? 'sent' : ($paid >= $inv->total_minor ? 'paid' : 'part_paid');
        if ($new !== $inv->status) {
            $inv->update(['status' => $new]);
        }
    }

    /** Customer statement: invoices and payments, chronological, running balance owed. */
    public function statement(Customer $c, ?string $asOf = null): array
    {
        $asOf ??= now()->toDateString();
        $lines = [];
        $invs = Invoice::where('customer_id', $c->id)->whereIn('status', ['sent', 'part_paid', 'paid'])->where('issue_date', '<=', $asOf)->get();
        foreach ($invs as $i) {
            $lines[] = ['date' => $i->issue_date->toDateString(), 'type' => 'Invoice', 'ref' => $i->number, 'debit' => $i->total_minor, 'credit' => 0, 'sort' => 0];
            foreach (PaymentAllocation::where('invoice_id', $i->id)->with('transaction')->get() as $a) {
                $lines[] = ['date' => $a->transaction->posted_on->toDateString(), 'type' => $a->amount_minor < 0 ? 'Payment reversed' : 'Payment', 'ref' => $i->number, 'debit' => $a->amount_minor < 0 ? -$a->amount_minor : 0, 'credit' => $a->amount_minor > 0 ? $a->amount_minor : 0, 'sort' => 1];
            }
        }
        usort($lines, fn ($a, $b) => [$a['date'], $a['sort']] <=> [$b['date'], $b['sort']]);
        $bal = 0;
        foreach ($lines as &$l) {
            $bal += $l['debit'] - $l['credit'];
            $l['balance'] = $bal;
        }

        return ['customer' => $c, 'lines' => $lines, 'balance' => $bal, 'as_of' => $asOf];
    }

    private function must(string $perm): void
    {
        if (! $this->cur->can($perm)) {
            throw new ForbiddenAction("Your role cannot do this ({$perm}).");
        }
    }
}
