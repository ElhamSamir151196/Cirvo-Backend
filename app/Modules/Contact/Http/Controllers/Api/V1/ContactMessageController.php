<?php

namespace App\Modules\Contact\Http\Controllers\Api\V1;

use App\Modules\Contact\Enums\ContactMessageStatus;
use App\Modules\Contact\Filters\ContactMessageFilters;
use App\Modules\Contact\Http\Resources\ContactMessageResource;
use App\Modules\Contact\Models\ContactMessage;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform operator: messages from the public Contact page.
 *
 * @tags Super admin
 */
final class ContactMessageController extends ApiController
{
    /**
     * List contact messages.
     *
     * Filters: `filter[status]=new|handled`, `filter[search]=`, `filter[date_from]`, `filter[date_to]`.
     */
    public function index(Request $request): JsonResponse
    {
        $page = ContactMessageFilters::fromRequest($request)
            ->apply(ContactMessage::query()->with('handler'))
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->ok(ContactMessageResource::collection($page));
    }

    public function show(ContactMessage $contactMessage): JsonResponse
    {
        return $this->ok(new ContactMessageResource($contactMessage->load('handler')));
    }

    /** Mark a message as handled (someone replied). Doing it twice keeps the first handler. */
    public function handle(Request $request, ContactMessage $contactMessage): JsonResponse
    {
        if ($contactMessage->status !== ContactMessageStatus::Handled) {
            $contactMessage->forceFill([
                'status' => ContactMessageStatus::Handled,
                'handled_by' => $request->user()?->getAuthIdentifier(),
                'handled_at' => now(),
            ])->save();
        }

        return $this->ok(new ContactMessageResource($contactMessage->load('handler')), __('api.contact.handled'));
    }
}
