<?php

namespace App\Modules\SuperAdmin\Enums;

/** Actions recorded in platform_audit_logs. */
enum PlatformAuditAction: string
{
    case OrganizationApproved = 'organization.approved';
    case OrganizationRejected = 'organization.rejected';
    case OrganizationSuspended = 'organization.suspended';
    case OrganizationReactivated = 'organization.reactivated';
    /** Support access to a company's activity history (the SRS asks for it to be audited). */
    case OrganizationHistoryViewed = 'organization.history_viewed';
    case UserSuspended = 'user.suspended';
    case UserReactivated = 'user.reactivated';
    case UserSessionsRevoked = 'user.sessions_revoked';
    case UserHistoryViewed = 'user.history_viewed';
}
