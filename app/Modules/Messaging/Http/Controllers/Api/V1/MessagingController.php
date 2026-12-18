<?php

namespace App\Modules\Messaging\Http\Controllers\Api\V1;

use App\Modules\Messaging\DTOs\Viewer;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Services\ConversationAccess;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\Request;

/** Shared by the messaging controllers: the viewer and the conversations they may read. */
abstract class MessagingController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(protected readonly ConversationAccess $access) {}

    protected function viewer(Request $request): Viewer
    {
        $viewer = $this->access->viewer($this->actor($request), $this->organization($request)->id);
        abort_if($viewer === null, 403);

        return $viewer;
    }

    /** A conversation the viewer can't read is reported as missing (its existence isn't revealed). */
    protected function readable(Viewer $viewer, Conversation $conversation): Conversation
    {
        abort_unless($this->access->canRead($viewer, $conversation), 404);

        return $conversation;
    }
}
