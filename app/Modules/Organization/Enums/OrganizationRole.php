<?php

namespace App\Modules\Organization\Enums;

/**
 * Roles inside an organization (SRS §3). Stored as global Spatie roles and assigned per
 * organization (Spatie "teams" mode, team = organization), so one user can be an admin in
 * one company and a student in another.
 */
enum OrganizationRole: string
{
    case Admin = 'admin';
    case Mentor = 'mentor';
    case Student = 'student';

    /**
     * Default permissions of each role. Kept in code so every environment gets the same matrix;
     * RolesAndPermissionsSeeder syncs it to the database.
     *
     * @return array<int, Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Mentor => [
                Permission::OfficeEnter,
                Permission::MessagesSend,
                Permission::SchedulesViewOwn,
                Permission::AttendanceViewOwn,
                Permission::AttendanceViewStudents,
                Permission::ReportsView,
                Permission::RecordingsCreate,
                Permission::RecordingsView,
            ],
            self::Student => [
                Permission::OfficeEnter,
                Permission::MessagesSend,
                Permission::SchedulesViewOwn,
                Permission::AttendanceViewOwn,
                Permission::RecordingsView,
            ],
        };
    }
}
