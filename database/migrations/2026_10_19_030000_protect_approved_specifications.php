<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION reject_specification_snapshot_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'approved specification snapshots are immutable';
                END;
                $$ LANGUAGE plpgsql;
                CREATE TRIGGER specification_snapshots_immutable
                BEFORE UPDATE OR DELETE ON specification_snapshots
                FOR EACH ROW EXECUTE FUNCTION reject_specification_snapshot_mutation();
                SQL);

            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER specification_snapshots_immutable_update
                BEFORE UPDATE ON specification_snapshots
                BEGIN SELECT RAISE(ABORT, 'approved specification snapshots are immutable'); END;
                CREATE TRIGGER specification_snapshots_immutable_delete
                BEFORE DELETE ON specification_snapshots
                BEGIN SELECT RAISE(ABORT, 'approved specification snapshots are immutable'); END;
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS specification_snapshots_immutable ON specification_snapshots; DROP FUNCTION IF EXISTS reject_specification_snapshot_mutation();');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS specification_snapshots_immutable_update; DROP TRIGGER IF EXISTS specification_snapshots_immutable_delete;');
        }
    }
};
