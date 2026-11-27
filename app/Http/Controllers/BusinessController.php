<?php

namespace App\Http\Controllers;

use App\Services\BusinessService;
use App\Support\Money;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function index(Request $r)
    {
        $list = $r->user()->businesses()->orderBy('name')->get();
        if ($list->isEmpty()) {
            return redirect()->route('businesses.create');
        }

        return view('businesses.index', ['businesses' => $list]);
    }

    public function create()
    {
        return view('businesses.create', ['currencies' => BusinessService::CURRENCIES]);
    }

    public function store(Request $r, BusinessService $svc)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'type' => 'required|string|max:40', 'currency' => 'required|in:'.implode(',', BusinessService::CURRENCIES),
            'fy_start_month' => 'required|integer|between:1,12',
            'accounts' => 'required|array|min:1', 'accounts.*.name' => 'nullable|string|max:80', 'accounts.*.kind' => 'required|in:bank,mobile_money,cash',
            'accounts.*.opening' => 'nullable|string|max:20',
        ]);
        $accounts = collect($d['accounts'])->filter(fn ($a) => trim((string) ($a['name'] ?? '')) !== '')->map(fn ($a) => ['name' => $a['name'], 'kind' => $a['kind'], 'opening_minor' => Money::parse((string) ($a['opening'] ?? '0'), $d['currency'])->minor])->values()->all();
        $b = $svc->create($r->user(), $d['name'], $d['type'], $d['currency'], (int) $d['fy_start_month'], $accounts);

        return redirect()->route('dashboard', $b)->with('ok', 'Business created. Import a statement to get started.');
    }

    public function acceptInvitation(Request $r, string $token, BusinessService $svc)
    {
        try {
            $b = $svc->accept($token, $r->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('businesses.index')->with('error', $e->getMessage());
        }

        return redirect()->route('dashboard', $b)->with('ok', 'You have joined '.$b->name.'.');
    }
}
