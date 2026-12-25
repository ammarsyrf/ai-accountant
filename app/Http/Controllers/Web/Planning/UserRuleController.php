<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Planning;

use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Models\Category;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UserRuleController extends Controller
{
    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'match_type' => ['required', 'in:merchant,description,any'],
            'pattern' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $category = Category::query()->forOwner($user)->whereKey((int) $validated['category_id'])->first();
        abort_unless($category instanceof Category, 403);

        $id = DB::table('user_rules')->insertGetId([
            'user_id' => $user->id,
            'match_type' => $validated['match_type'],
            'pattern' => trim($validated['pattern']),
            'category_id' => $category->id,
            'priority' => (int) ($validated['priority'] ?? 100),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record(
            action: 'user_rule.created',
            actor: $user,
            newValues: ['rule_id' => $id, 'pattern' => $validated['pattern'], 'category_id' => $category->id],
            request: $request,
        );

        return back()->with('status', 'Aturan kategori berhasil ditambahkan.');
    }

    public function update(Request $request, int $ruleId, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rule = DB::table('user_rules')->where('id', $ruleId)->first();
        abort_if($rule === null, 404);
        abort_unless((int) $rule->user_id === $user->id, 403);

        $validated = $request->validate([
            'match_type' => ['sometimes', 'in:merchant,description,any'],
            'pattern' => ['sometimes', 'string', 'max:255'],
            'category_id' => ['sometimes', 'integer'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['category_id'])) {
            $category = Category::query()->forOwner($user)->whereKey((int) $validated['category_id'])->first();
            abort_unless($category instanceof Category, 403);
        }

        $validated['updated_at'] = now();
        DB::table('user_rules')->where('id', $ruleId)->update($validated);

        $audit->record(
            action: 'user_rule.updated',
            actor: $user,
            newValues: ['rule_id' => $ruleId],
            request: $request,
        );

        return back()->with('status', 'Aturan kategori diperbarui.');
    }

    public function destroy(Request $request, int $ruleId, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rule = DB::table('user_rules')->where('id', $ruleId)->first();
        abort_if($rule === null, 404);
        abort_unless((int) $rule->user_id === $user->id, 403);

        DB::table('user_rules')->where('id', $ruleId)->delete();

        $audit->record(
            action: 'user_rule.deleted',
            actor: $user,
            newValues: ['rule_id' => $ruleId],
            request: $request,
        );

        return back()->with('status', 'Aturan kategori dihapus.');
    }
}
