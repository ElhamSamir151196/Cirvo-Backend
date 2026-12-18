<?php

namespace App\Modules\Messaging\Enums;

enum ConversationKind: string
{
    case Channel = 'channel';
    case Direct = 'direct';
}
