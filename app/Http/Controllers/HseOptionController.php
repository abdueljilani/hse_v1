<?php

namespace App\Http\Controllers;

use App\Models\HseOption;
use App\Models\HseReport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Admin page for the dropdown lists used by the Safe.Net report form. */
class HseOptionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $usage = [];
        foreach (HseOption::GROUPS as $group) {
            $usage[$group] = HseReport::query()->whereNotNull($group)
                ->selectRaw("{$group} as k, COUNT(*) as total")->groupBy($group)
                ->pluck('total', 'k')->map(fn ($n) => (int) $n)->all();
            // Text typed after choosing "Other" counts as a use of "Other".
            $usage[$group]['other'] = ($usage[$group]['other'] ?? 0) + $this->freeTextCount($group);
        }

        $options = HseOption::query()->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (HseOption $o) => $o->only(['id', 'group', 'key', 'label_en', 'label_ar', 'sort_order', 'is_active'])
                + ['usage' => $usage[$o->group][$o->key] ?? 0])
            ->groupBy('group');

        return Inertia::render('Admin/Options/Index', [
            'groups' => HseOption::GROUPS,
            'options' => $options,
            'labels' => array_filter(__('messages'), 'is_string'),
            'success' => session('success'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'group' => ['required', Rule::in(HseOption::GROUPS)],
            'label_ar' => ['required', 'string', 'max:255'],
            'label_en' => ['required', 'string', 'max:255'],
        ]);

        $data['key'] = $this->uniqueKey($data['group'], $data['label_en']);
        $data['sort_order'] = (int) HseOption::where('group', $data['group'])->max('sort_order') + 10;
        HseOption::create($data + ['is_active' => true]);

        return back()->with('success', __('messages.option_added'));
    }

    public function update(Request $request, HseOption $option)
    {
        $this->authorizeAdmin($request);

        $option->update($request->validate([
            'label_ar' => ['sometimes', 'required', 'string', 'max:255'],
            'label_en' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return back()->with('success', __('messages.option_updated'));
    }

    /** Swap the option with its neighbour in the same group. */
    public function move(Request $request, HseOption $option)
    {
        $this->authorizeAdmin($request);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $siblings = HseOption::where('group', $option->group)->orderBy('sort_order')->orderBy('id')->get()->values();
        $index = $siblings->search(fn ($o) => $o->id === $option->id);
        $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;

        if ($swapIndex >= 0 && $swapIndex < $siblings->count()) {
            // Re-number the whole group so equal sort_order values cannot block the swap.
            $ordered = $siblings->all();
            [$ordered[$index], $ordered[$swapIndex]] = [$ordered[$swapIndex], $ordered[$index]];
            foreach ($ordered as $i => $o) {
                $o->update(['sort_order' => ($i + 1) * 10]);
            }
        }

        return back();
    }

    /** Delete an unused option; options already used by reports can only be deactivated. */
    public function destroy(Request $request, HseOption $option)
    {
        $this->authorizeAdmin($request);

        if (HseReport::where($option->group, $option->key)->exists() || ($option->key === 'other' && $this->freeTextCount($option->group) > 0)) {
            return back()->withErrors(['option' => __('messages.option_in_use')]);
        }

        $option->delete();

        return back()->with('success', __('messages.option_deleted'));
    }

    /** Reports whose value in this group is free text (not one of the group's keys). */
    private function freeTextCount(string $group): int
    {
        return HseReport::query()->whereNotNull($group)->where($group, '!=', '')
            ->whereNotIn($group, HseOption::keysFor($group))->count();
    }

    private function uniqueKey(string $group, string $label): string
    {
        $base = Str::slug($label, '_') ?: 'option';
        $base = Str::limit($base, 80, '');
        $key = $base;
        for ($i = 2; HseOption::where('group', $group)->where('key', $key)->exists(); $i++) {
            $key = $base . '_' . $i;
        }

        return $key;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }
}
