<?php

namespace App\Services;

use App\Models\CategorisationRule;
use App\Models\Category;
use App\Models\Transaction;

/** Rule based categorisation. Corrections by users train (learn) new rules. */
class Categoriser
{
    /** Normalise a description into a stable signature: strip digits, masks, punctuation, "(synthetic)". */
    public static function signature(string $desc): string
    {
        $s = mb_strtolower($desc);
        $s = preg_replace('/\(synthetic\)/', ' ', $s);
        $s = preg_replace('/[0-9•*]+/u', ' ', $s);
        $s = preg_replace('/[^a-z ]+/', ' ', $s);
        $words = array_values(array_filter(preg_split('/\s+/', trim($s)), fn ($w) => strlen($w) > 2 && ! in_array($w, ['the', 'and', 'ref', 'trf', 'pay', 'till', 'bill', 'customer', 'payment', 'from', 'for'], true)));

        return implode(' ', array_slice($words, 0, 3));
    }

    /** @return array<int,array{pattern:string,category_id:int,id:int}> */
    public function loadRules(): array
    {
        return CategorisationRule::where('active', true)->orderBy('priority')->orderBy('id')->get()
            ->map(fn ($r) => ['id' => $r->id, 'pattern' => mb_strtolower($r->pattern), 'category_id' => $r->category_id])->all();
    }

    /** @param array<int,array> $rules */
    public function match(string $description, array $rules): ?array
    {
        $d = mb_strtolower($description);
        $sig = self::signature($description);
        foreach ($rules as $r) {
            if ($r['pattern'] !== '' && (str_contains($d, $r['pattern']) || str_contains($sig, $r['pattern']))) {
                return $r;
            }
        }

        return null;
    }

    public function suggest(Transaction $t): ?array
    {
        $r = $this->match($t->description, $this->loadRules());
        if ($r) {
            return ['category' => Category::find($r['category_id']), 'rule' => CategorisationRule::find($r['id'])];
        }

        return null;
    }

    /** Create (or reuse) a learned rule from a user correction. */
    public function learn(Transaction $t, Category $category): ?CategorisationRule
    {
        $sig = self::signature($t->description);
        if ($sig === '') {
            return null;
        }
        $rule = CategorisationRule::where('pattern', $sig)->first();
        if ($rule) {
            if ($rule->category_id !== $category->id) {
                $rule->update(['category_id' => $category->id, 'source' => 'learned']);
            }

            return $rule;
        }

        return CategorisationRule::create(['pattern' => $sig, 'category_id' => $category->id, 'source' => 'learned', 'priority' => 200]);
    }
}
