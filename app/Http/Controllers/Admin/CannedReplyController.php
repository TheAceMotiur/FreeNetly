<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CannedReply;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CannedReplyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $reply = CannedReply::create($data);
        Activity::log('canned_reply.created', 'Saved reply "'.$reply->title.'" created.', ['canned_reply_id' => $reply->id]);

        return back()->with('status', 'Saved reply "'.$reply->title.'" is ready to use.');
    }

    public function destroy(CannedReply $cannedReply): RedirectResponse
    {
        $title = $cannedReply->title;
        $cannedReply->delete();
        Activity::log('canned_reply.deleted', 'Saved reply "'.$title.'" deleted.');

        return back()->with('status', 'Saved reply "'.$title.'" is deleted.');
    }
}
