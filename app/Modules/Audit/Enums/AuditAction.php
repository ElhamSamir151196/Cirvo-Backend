<?php

namespace App\Modules\Audit\Enums;

/**
 * Every action written to the audit log. The value is stored and sent to clients,
 * which translate it (web: audit.actions.{value}).
 */
enum AuditAction: string
{
    case MemberInvited = 'member.invited';
    case InvitationResent = 'invitation.resent';
    case InvitationRevoked = 'invitation.revoked';
    case InvitationAccepted = 'invitation.accepted';
    case MemberRoleChanged = 'member.role_changed';
    case MemberTeamChanged = 'member.team_changed';
    case MemberSuspended = 'member.suspended';
    case MemberReactivated = 'member.reactivated';
    case MemberRemoved = 'member.removed';
    case MemberSessionsRevoked = 'member.sessions_revoked';
    case TeamCreated = 'team.created';
    case TeamRenamed = 'team.renamed';
    case TeamDeleted = 'team.deleted';
    case SettingsUpdated = 'settings.updated';
}
