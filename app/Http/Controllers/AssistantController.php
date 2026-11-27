<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\Assistant\AssistantEngine;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function index()
    {
        $this->can('assistant.use');

        return view('assistant', ['suggestions' => AssistantEngine::SUGGESTIONS, 'answer' => null, 'question' => null]);
    }

    public function ask(Request $r, AssistantEngine $engine)
    {
        $this->can('assistant.use');
        $d = $r->validate(['question' => 'required|string|max:200']);
        $a = $engine->ask($d['question']);
        app(\App\Services\AuditService::class)->record('assistant.asked', null, null, ['intent' => $a->intent, 'supported' => $a->supported]);

        return view('assistant', ['suggestions' => AssistantEngine::SUGGESTIONS, 'answer' => $a, 'question' => $d['question']]);
    }
}
