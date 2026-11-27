<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\CategorisationRule;
use App\Models\Category;
use App\Models\Invitation;
use App\Models\PeriodLock;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BusinessService;
use App\Services\PeriodService;
use App\Tenancy\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SettingsController extends Controller
{
    public function index(Request $r, CurrentBusiness $cur, $business = null, $tab = null)
    {
        $tab = in_array($r->route('tab'), ['business', 'team', 'periods', 'audit', 'rules', 'tokens', 'security']) ? $r->route('tab') : 'business';
        $b = $cur->business();
        $data = ['tab' => $tab, 'categories' => Category::orderBy('name')->get()];
        if ($tab === 'team') {
            $data['members'] = $b->users()->orderBy('name')->get();
            $data['invitations'] = Invitation::whereNull('accepted_at')->whereNull('revoked_at')->latest()->get();
            $data['roles'] = BusinessService::ROLES;
        } elseif ($tab === 'periods') {
            $months = collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
            $data['months'] = $months;
            $data['locks'] = PeriodLock::all()->keyBy('month');
            $data['requests'] = ApprovalRequest::with('requester')->where('type', 'period_reopen')->latest()->limit(20)->get();
        } elseif ($tab === 'audit') {
            $this->can('audit.view');
            $q = AuditLog::with('user')->orderByDesc('id');
            if ($r->filled('action')) {
                $q->where('action', 'like', str_replace(['%', '_'], ['\%', '\_'], $r->query('action')).'%');
            }
            $data['logs'] = $q->paginate(40)->withQueryString();
        } elseif ($tab === 'rules') {
            $data['rules'] = CategorisationRule::with('category')->orderBy('priority')->orderBy('id')->get();
        } elseif ($tab === 'tokens') {
            $data['tokens'] = ApiToken::latest()->get();
            $data['new_token'] = session('new_token');
        }

        return view('settings', $data);
    }

    public function invite(Request $r, BusinessService $svc)
    {
        $d = $r->validate(['email' => 'required|email', 'role' => 'required|in:accountant,bookkeeper,viewer']);
        [, $token] = $svc->invite($d['email'], $d['role']);

        return back()->with('ok', 'Invitation created. Share this one-time link with '.$d['email'].' (email delivery is not configured): '.route('invitations.accept', $token));
    }

    public function role(Request $r, $business, User $member, BusinessService $svc)
    {
        abort_unless($member->businesses()->where('businesses.id', app(CurrentBusiness::class)->id())->exists(), 404);
        $svc->changeRole($member, $r->validate(['role' => 'required|in:owner,accountant,bookkeeper,viewer'])['role']);

        return back()->with('ok', 'Role updated.');
    }

    public function lock(Request $r, PeriodService $svc)
    {
        $m = $r->validate(['month' => ['required', 'regex:/^\d{4}-\d{2}$/']])['month'];
        $svc->lock($m);

        return back()->with('ok', "{$m} is now closed. Changes in it are blocked.");
    }

    public function reopenRequest(Request $r, PeriodService $svc)
    {
        $d = $r->validate(['month' => ['required', 'regex:/^\d{4}-\d{2}$/'], 'reason' => 'required|string|min:8|max:300']);
        $svc->requestReopen($d['month'], $d['reason']);

        return back()->with('ok', 'Reopen request sent for owner approval.');
    }

    public function category(Request $r)
    {
        $this->can('categories.manage');
        $d = $r->validate(['name' => 'required|string|max:60', 'kind' => 'required|in:income,expense']);
        $c = Category::create($d);
        app(AuditService::class)->record('category.created', $c, null, $d);

        return back()->with('ok', 'Category added.');
    }

    public function rule(Request $r)
    {
        $this->can('rules.manage');
        $d = $r->validate(['pattern' => 'required|string|min:3|max:80', 'category_id' => 'required|integer']);
        $rule = CategorisationRule::create(['pattern' => mb_strtolower($d['pattern']), 'category_id' => Category::findOrFail($d['category_id'])->id, 'source' => 'manual', 'priority' => 50]);
        app(AuditService::class)->record('rule.created', $rule, null, $d);

        return back()->with('ok', 'Rule added.');
    }

    public function token(Request $r, CurrentBusiness $cur)
    {
        $this->can('tokens.manage');
        $d = $r->validate(['name' => 'required|string|max:60', 'ability' => 'required|in:read,write']);
        $plain = 'bl_'.Str::random(40);
        $t = ApiToken::create(['user_id' => $cur->user()->id, 'name' => $d['name'], 'ability' => $d['ability'], 'token_hash' => hash('sha256', $plain)]);
        app(AuditService::class)->record('token.created', $t, null, ['name' => $d['name'], 'ability' => $d['ability']]);

        return back()->with('new_token', $plain);
    }

    public function revokeToken($business, ApiToken $token)
    {
        $this->can('tokens.manage');
        $token->update(['revoked_at' => now()]);
        app(AuditService::class)->record('token.revoked', $token);

        return back()->with('ok', 'Token revoked.');
    }

    public function updateBusiness(Request $r, CurrentBusiness $cur)
    {
        $this->can('business.manage');
        $d = $r->validate(['name' => 'required|string|max:120', 'type' => 'required|string|max:40', 'fy_start_month' => 'required|integer|between:1,12']);
        $b = $cur->business();
        $before = $b->only(['name', 'type', 'fy_start_month']);
        $b->update($d);
        app(AuditService::class)->record('business.updated', $b, $before, $d);

        return back()->with('ok', 'Business updated. (Currency cannot be changed after data exists.)');
    }
}
