<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Support\Activity;
use App\Support\EmailTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailTemplateController extends Controller
{
    public function index(): View
    {
        return view('admin.email-templates.index', [
            'templates' => EmailTemplate::all()->keyBy('key'),
            'list' => EmailTemplates::LIST,
        ]);
    }

    public function edit(Request $request, string $key): View
    {
        abort_unless(array_key_exists($key, EmailTemplates::LIST), 404);

        return view('admin.email-templates.edit', [
            'key' => $key,
            'name' => EmailTemplates::LIST[$key],
            'template' => EmailTemplate::where('key', $key)->first(),
            'placeholders' => EmailTemplates::placeholders($key),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, EmailTemplates::LIST), 404);

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
        ]);

        $subject = trim((string) ($data['subject'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));

        if ($subject === '' && $body === '') {
            EmailTemplate::where('key', $key)->delete();

            return redirect()->route('admin.email-templates.index')
                ->with('status', '"'.EmailTemplates::LIST[$key].'" uses the built-in text again.');
        }

        EmailTemplate::updateOrCreate(['key' => $key], [
            'name' => EmailTemplates::LIST[$key],
            'subject' => $subject !== '' ? $subject : null,
            'body' => $body !== '' ? $body : null,
            'is_active' => $request->boolean('is_active'),
        ]);

        Activity::log('email_template.updated', 'Email template "'.EmailTemplates::LIST[$key].'" saved.');

        return redirect()->route('admin.email-templates.edit', $key)
            ->with('status', 'Template saved. New emails of this type use your text.');
    }

    public function destroy(string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, EmailTemplates::LIST), 404);

        EmailTemplate::where('key', $key)->delete();
        Activity::log('email_template.reset', 'Email template "'.EmailTemplates::LIST[$key].'" reset to the built-in text.');

        return redirect()->route('admin.email-templates.index')
            ->with('status', '"'.EmailTemplates::LIST[$key].'" uses the built-in text again.');
    }
}
