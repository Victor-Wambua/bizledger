<?php

/** Role -> permission matrix (single source for policies, UI and API). */
$read = ['business.view', 'transactions.view', 'invoices.view', 'expenses.view', 'reports.view', 'assistant.use', 'audit.view', 'export'];
$work = ['import.run', 'transactions.categorise', 'transactions.cash', 'invoices.manage', 'expenses.manage', 'reconcile.propose', 'rules.manage'];
$approve = ['reconcile.approve', 'transactions.correct', 'periods.lock', 'periods.reopen.request', 'approvals.decide.match', 'categories.manage'];

return [
    'owner' => array_merge($read, $work, $approve, ['team.manage', 'periods.reopen.approve', 'approvals.decide.correction', 'business.manage', 'tokens.manage']),
    'accountant' => array_merge($read, $work, $approve, ['tokens.manage']),
    'bookkeeper' => array_merge(['business.view', 'transactions.view', 'invoices.view', 'expenses.view', 'audit.view'], $work),
    'viewer' => $read,
];
