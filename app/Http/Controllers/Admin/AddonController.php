<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AddonController extends Controller
{
    public function index(): View
    {
        return view('admin.addons.index', [
            'addons' => Addon::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $addon = Addon::create($data);

        Activity::log('addon.created', 'Created extra "'.$addon->name.'".', ['addon_id' => $addon->id], [
            'price' => ['old' => '', 'new' => (string) $addon->price],
            'is_active' => ['old' => '', 'new' => $addon->is_active ? 'yes' : 'no'],
        ]);

        return redirect()->route('admin.addons.index')->with('status', 'Extra "'.$addon->name.'" is added. It now shows on the hosting plans page.');
    }

    public function update(Request $request, Addon $addon): RedirectResponse
    {
        $old = $addon->only(['name', 'description', 'price', 'is_active', 'sort_order']);

        $addon->update($this->validated($request));

        $new = $addon->fresh()->only(['name', 'description', 'price', 'is_active', 'sort_order']);

        Activity::log('addon.updated', 'Updated extra "'.$addon->name.'".', ['addon_id' => $addon->id], Activity::changes($old, $new));

        return back()->with('status', 'Extra "'.$addon->name.'" is saved. New orders use the new price.');
    }

    public function destroy(Addon $addon): RedirectResponse
    {
        $name = $addon->name;
        $addon->delete();

        Activity::log('addon.deleted', 'Deleted extra "'.$name.'".');

        return back()->with('status', 'Extra "'.$name.'" is deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            'price' => round((float) $data['price'], 2),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
