<?php

namespace App\Modules\Organization\Enums;

/**
 * Every permission the API checks. Policies and the web/mobile UI use these exact strings
 * (they are returned in the login / me response so clients can hide controls; the server
 * still enforces every one of them).
 */
enum Permission: string
{
    case OfficeEnter = 'office.enter';
    case MessagesSend = 'messages.send';
    case MessagesManage = 'messages.manage';

    case MembersView = 'members.view';
    case MembersManage = 'members.manage';

    case WorkspacesManage = 'workspaces.manage';
    case RoomsManage = 'rooms.manage';
    case AccessLinksManage = 'access_links.manage';

    case SchedulesViewOwn = 'schedules.view_own';
    case SchedulesManage = 'schedules.manage';

    case AttendanceViewOwn = 'attendance.view_own';
    case AttendanceViewStudents = 'attendance.view_students';
    case AttendanceAdjust = 'attendance.adjust';

    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';

    case RecordingsCreate = 'recordings.create';
    case RecordingsView = 'recordings.view';

    case SettingsManage = 'settings.manage';
    case BillingManage = 'billing.manage';
    case AuditView = 'audit.view';
}
