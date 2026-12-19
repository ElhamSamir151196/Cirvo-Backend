<?php

namespace App\Modules\Contact\Http\Controllers\Api\V1;

use App\Modules\Contact\Actions\SendContactMessageAction;
use App\Modules\Contact\Http\Requests\SendContactMessageRequest;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;

/**
 * Public website: the Contact page form.
 *
 * @tags Contact
 */
final class ContactController extends ApiController
{
    /**
     * Send a message to the Cirvo team.
     *
     * No account needed. Limited to a few messages per hour per address.
     */
    public function store(SendContactMessageRequest $request, SendContactMessageAction $action): JsonResponse
    {
        // A filled honeypot gets the same answer, so bots learn nothing, but nothing is stored.
        if (! $request->isBot()) {
            $action->execute($request->toDto());
        }

        return $this->created(null, __('api.contact.sent'));
    }
}
