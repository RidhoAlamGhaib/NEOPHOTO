<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * On MySQL 5.7 / older MariaDB (explicit_defaults_for_timestamp OFF) the first NOT NULL
     * TIMESTAMP column of a table silently gets ON UPDATE CURRENT_TIMESTAMP. For
     * attendances.clock_in_at that meant every later update (break, clock out, new photo)
     * replaced the clock-in time with the time of that update. Re-declaring the columns
     * drops the ON UPDATE (a no-op where the server never added it). Clock-in times already
     * overwritten come back from created_at, set when the guest clocked in (a few seconds
     * later) and never overwritten.
     */
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE `attendances` MODIFY `clock_in_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        DB::statement('ALTER TABLE `softfile_sessions` MODIFY `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        DB::statement('ALTER TABLE `membership_registration_verifications`'
            .' MODIFY `expires_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            .' MODIFY `last_sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');

        DB::statement('UPDATE `attendances` SET `clock_in_at` = `created_at`'
            .' WHERE `created_at` IS NOT NULL AND `clock_in_at` > `created_at` + INTERVAL 2 MINUTE');
    }

    public function down(): void
    {
        // Nothing to undo: the old behaviour was a server quirk, not a design.
    }
};
