<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::latest('id')->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.announcements.create', [
            'announcement' => new Announcement(['is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $announcement = Announcement::create($this->validated($request));
        Activity::log('announcement.created', 'Created announcement "'.$announcement->title.'"', ['announcement_id' => $announcement->id]);

        return redirect()->route('admin.announcements.index')->with('status', 'Announcement "'.$announcement->title.'" created.');
    }

    public function edit(Announcement $announcement): View
    {
        return view('admin.announcements.edit', [
            'announcement' => $announcement,
        ]);
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request));
        Activity::log('announcement.updated', 'Updated announcement "'.$announcement->title.'"', ['announcement_id' => $announcement->id]);

        return redirect()->route('admin.announcements.index')->with('status', 'Announcement "'.$announcement->title.'" saved.');
    }

    public function toggle(Announcement $announcement): RedirectResponse
    {
        $announcement->update(['is_active' => ! $announcement->is_active]);
        Activity::log('announcement.toggled', 'Announcement "'.$announcement->title.'" is now '.($announcement->is_active ? 'active' : 'hidden').'.');

        return back()->with('status', 'Announcement "'.$announcement->title.'" is now '.($announcement->is_active ? 'active' : 'hidden').'.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $title = $announcement->title;
        $announcement->delete();
        Activity::log('announcement.deleted', 'Deleted announcement "'.$title.'"');

        return back()->with('status', 'Announcement "'.$title.'" deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'title' => $data['title'],
            'body' => $data['body'],
            'expires_at' => ! empty($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
