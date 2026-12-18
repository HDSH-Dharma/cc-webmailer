<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Supabase only: publish every table in `public` to Realtime and lock them with RLS.
 *
 * Laravel connects as the `postgres` role, which bypasses RLS, so the app is unaffected.
 * Browsers (anon / authenticated roles) get nothing unless a policy allows it, which
 * is what keeps `sessions`, `cache`, `jobs` etc. private even though they are published.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->isSupabase()) {
            return;
        }

        // Covers tables created later too; the guard makes a re-run safe.
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_publication_namespace pn
                    JOIN pg_publication p ON p.oid = pn.pnpubid
                    JOIN pg_namespace n ON n.oid = pn.pnnspid
                    WHERE p.pubname = 'supabase_realtime' AND n.nspname = 'public'
                ) THEN
                    ALTER PUBLICATION supabase_realtime ADD TABLES IN SCHEMA public;
                END IF;
            END $$;
        SQL);

        foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'") as $table) {
            DB::statement('ALTER TABLE "public"."'.$table->tablename.'" ENABLE ROW LEVEL SECURITY');
        }

        DB::statement('DROP POLICY IF EXISTS "own registrations" ON public.registrations');
        DB::statement('CREATE POLICY "own registrations" ON public.registrations FOR SELECT TO authenticated USING (auth_user_id = auth.uid())');
        DB::statement('GRANT SELECT ON public.registrations TO authenticated');
    }

    public function down(): void
    {
        if (! $this->isSupabase()) {
            return;
        }

        DB::statement('DROP POLICY IF EXISTS "own registrations" ON public.registrations');
        DB::statement('ALTER PUBLICATION supabase_realtime DROP TABLES IN SCHEMA public');
    }

    private function isSupabase(): bool
    {
        return DB::getDriverName() === 'pgsql'
            && DB::scalar("SELECT 1 FROM pg_publication WHERE pubname = 'supabase_realtime'") !== null;
    }
};
