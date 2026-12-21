<?php

namespace App\Domain\Content\Forms;

use App\Enums\FormType;
use App\Events\FormSubmitted;
use App\Models\FormSubmission;
use Illuminate\Http\Request;

/**
 * Keeps one of the smaller forms (wholesale, events, space scenting, early
 * access, careers) in form_submissions and tells the team (FormSubmitted:
 * the team's notice and the sender's message-received e-mail). The
 * contact columns are their own; the rest of the form goes into data,
 * keyed by the form's field names.
 */
class RecordFormSubmission
{
    /**
     * @param  array{name?: string|null, email?: string|null, phone?: string|null, company?: string|null}  $contact
     * @param  array<string, mixed>  $data
     * @param  list<string>  $attachments  Paths on the private disk.
     */
    public function __invoke(FormType $type, Request $request, array $contact, array $data, array $attachments = []): FormSubmission
    {
        $submission = FormSubmission::query()->create([
            'type' => $type,
            'user_id' => $request->user()?->getKey(),
            'name' => $contact['name'] ?? null,
            'email' => $contact['email'] ?? null,
            'phone' => $contact['phone'] ?? null,
            'company' => $contact['company'] ?? null,
            'data' => $data,
            'attachments' => $attachments === [] ? null : $attachments,
            'locale' => app()->getLocale(),
            'ip_address' => $request->ip(),
        ]);

        FormSubmitted::dispatch($submission);

        return $submission;
    }
}
