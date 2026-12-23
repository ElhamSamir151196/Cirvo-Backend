<?php

namespace App\Modules\Audit\Enums;

/**
 * Every action written to the audit log. The value is stored and sent to clients,
 * which translate it (web: audit.actions.{value}).
 */
enum AuditAction: string
{
    case MemberInvited = 'member.invited';
    case MemberCreated = 'member.created';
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
    case WorkspaceCreated = 'workspace.created';
    case WorkspaceUpdated = 'workspace.updated';
    case WorkspaceMapUpdated = 'workspace.map_updated';
    case WorkspaceDeleted = 'workspace.deleted';
    case RoomCreated = 'room.created';
    case RoomUpdated = 'room.updated';
    case RoomRulesChanged = 'room.rules_changed';
    case RoomMembersChanged = 'room.members_changed';
    case RoomDeleted = 'room.deleted';
    case LinkCreated = 'link.created';
    case LinkRevoked = 'link.revoked';
    case LinkUsed = 'link.used';
    case GuestApproved = 'guest.approved';
    case GuestDenied = 'guest.denied';
    case EntryApproved = 'entry.approved';
    case EntryDenied = 'entry.denied';
    case ScheduleCreated = 'schedule.created';
    case ScheduleUpdated = 'schedule.updated';
    case ScheduleDeleted = 'schedule.deleted';
    case SessionCancelled = 'session.cancelled';
    case SessionRestored = 'session.restored';
    case HolidayAdded = 'holiday.added';
    case HolidayRemoved = 'holiday.removed';
    case AbsenceAdded = 'absence.added';
    case AbsenceRemoved = 'absence.removed';
    case AttendanceAdjusted = 'attendance.adjusted';
    case CorrectionRequested = 'attendance.correction_requested';
    case CorrectionApproved = 'attendance.correction_approved';
    case CorrectionRejected = 'attendance.correction_rejected';
    case ReportScheduleCreated = 'report_schedule.created';
    case ReportScheduleDeleted = 'report_schedule.deleted';
    case ReportSentNow = 'report_schedule.sent_now';
    case ChannelCreated = 'channel.created';
    case ChannelUpdated = 'channel.updated';
    case ChannelArchived = 'channel.archived';
    case MessageRemoved = 'message.removed';
    case RecordingStarted = 'recording.started';
    case DriveConnected = 'drive.connected';
    case DriveFolderChanged = 'drive.folder_changed';
    case DriveDisconnected = 'drive.disconnected';
}
