<?php

namespace App\Support;

use App\Models\User;

/**
 * Role and permission rules (FR-04, FR-05, FR-06).
 *
 * - Admin: everything.
 * - Coach: only the teams assigned to them; can schedule matches and record results for those teams.
 * - Staff: only the modules the Admin gave them ("players", "teams", "matches", "training", "staff").
 *
 * Controllers call these before reading or changing data. A failed check returns HTTP 403.
 */
class Access
{
    /** Team IDs the user may see, or null for "all teams". */
    public static function teamScope(User $user): ?array
    {
        if ($user->isCoach()) {
            return $user->teams()->pluck('teams.id')->map(fn ($id) => (int) $id)->all();
        }

        return null;
    }

    public static function canSeeTeam(User $user, int $teamId): bool
    {
        $scope = self::teamScope($user);

        return $scope === null || in_array($teamId, $scope, true);
    }

    public static function canViewPlayers(User $user): bool
    {
        return $user->isAdmin() || $user->isCoach() || $user->hasModule('players');
    }

    public static function canManagePlayers(User $user): bool
    {
        return $user->isAdmin() || ($user->isStaff() && $user->hasModule('players'));
    }

    /** FR-37: Admin, Coach (own teams), Staff with the players module. */
    public static function canUpdateAvailability(User $user, int $teamId): bool
    {
        if ($user->isAdmin() || ($user->isStaff() && $user->hasModule('players'))) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    public static function canEditTeams(User $user): bool
    {
        return $user->isAdmin() || ($user->isStaff() && $user->hasModule('teams'));
    }

    public static function canViewMatches(User $user): bool
    {
        return $user->isAdmin() || $user->isCoach() || $user->hasModule('matches');
    }

    /** FR-28 / FR-29: Admin, Coach (own teams), Staff with the matches module. */
    public static function canScheduleMatch(User $user, int $teamId): bool
    {
        if ($user->isAdmin() || ($user->isStaff() && $user->hasModule('matches'))) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    /** FR-30 / UC-11: Coach (own teams) or Staff with the matches module. */
    public static function canRecordResult(User $user, int $teamId): bool
    {
        if ($user->isStaff() && $user->hasModule('matches')) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    public static function canViewTraining(User $user): bool
    {
        return $user->isAdmin() || $user->isCoach() || $user->hasModule('training');
    }

    /** FR-23 / FR-24: Admin, Coach (own teams), Staff with the training module. */
    public static function canScheduleTraining(User $user, int $teamId): bool
    {
        if ($user->isAdmin() || ($user->isStaff() && $user->hasModule('training'))) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    /** FR-25 / FR-26: Coach (own teams) or Staff with the training module. */
    public static function canRecordAttendance(User $user, int $teamId): bool
    {
        if ($user->isStaff() && $user->hasModule('training')) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    /** UC-05 / FR-33: only the Admin defines indicators. */
    public static function canManageIndicators(User $user): bool
    {
        return $user->isAdmin();
    }

    /** FR-34 / FR-35: the same people who record the match result. */
    public static function canRecordStatistics(User $user, int $teamId): bool
    {
        return self::canRecordResult($user, $teamId);
    }

    /** FR-36: Admin, Coach (own teams), Staff with the players or matches module. */
    public static function canViewStatistics(User $user, int $teamId): bool
    {
        if ($user->isAdmin() || ($user->isStaff() && ($user->hasModule('players') || $user->hasModule('matches')))) {
            return true;
        }

        return $user->isCoach() && self::canSeeTeam($user, $teamId);
    }

    /** UC-13 / FR-41: Admin and Coach (Coach limited to own teams by teamScope). */
    public static function canViewReports(User $user): bool
    {
        return $user->isAdmin() || $user->isCoach();
    }

    /** FR-21: only the Admin adds, edits and deactivates coach and staff records. */
    public static function canManageStaff(User $user): bool
    {
        return $user->isAdmin();
    }

    /** FR-22: Admin, and Staff with the teams or staff module. */
    public static function canViewStaffDirectory(User $user): bool
    {
        return $user->isAdmin() || ($user->isStaff() && ($user->hasModule('staff') || $user->hasModule('teams')));
    }

    /** FR-22: contact details only for the Admin and Staff with the staff module. */
    public static function canSeeStaffContacts(User $user): bool
    {
        return $user->isAdmin() || ($user->isStaff() && $user->hasModule('staff'));
    }

    public static function deny(string $message = 'You do not have permission to do this.'): never
    {
        abort(403, $message);
    }
}
