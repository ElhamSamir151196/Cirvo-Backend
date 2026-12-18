<?php

namespace App\Modules\Workspace\Exceptions;

use App\Shared\Exceptions\BusinessException;
use Symfony\Component\HttpFoundation\Response;

/** The default workspace can't be deleted (every organization keeps one office). */
final class WorkspaceProtected extends BusinessException
{
    protected string $errorCode = 'workspace_protected';

    protected int $status = Response::HTTP_CONFLICT;

    public function __construct()
    {
        parent::__construct(__('api.workspaces.protected'));
    }
}
