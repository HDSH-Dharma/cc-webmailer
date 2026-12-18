@extends('layouts.app')

@section('title', 'My tickets')

@section('content')
    @unless (config('services.supabase.url') && config('services.supabase.anon_key'))
        <div class="alert">Supabase is not configured (SUPABASE_URL / SUPABASE_ANON_KEY).</div>
    @else
        <p class="intro">Sign in with the email and password you registered with. This list updates live.</p>

        <form id="login" class="details" novalidate>
            <div class="row">
                <label for="email">Email</label>
                <div class="control"><input type="email" id="email" required autocomplete="username"></div>
            </div>
            <div class="row last">
                <label for="password">Password</label>
                <div class="control"><input type="password" id="password" required autocomplete="current-password"></div>
            </div>
            <p class="error" id="login-error" role="alert" hidden></p>
            <button class="button solid" type="submit">Sign in</button>
        </form>

        <section id="list" hidden>
            <div class="details" id="rows"></div>
            <button class="button" id="logout" type="button">Sign out</button>
        </section>

        <script type="module">
            import { createClient } from 'https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2/+esm';

            const db = createClient(@json(config('services.supabase.url')), @json(config('services.supabase.anon_key')));
            const $ = (id) => document.getElementById(id);
            let channel;

            async function render() {
                const { data, error } = await db.from('registrations').select('*').order('id', { ascending: false });
                if (error) { $('rows').textContent = error.message; return; }
                $('rows').replaceChildren(...data.map((r) => {
                    const row = document.createElement('div');
                    row.className = 'row';
                    const label = Object.assign(document.createElement('span'), { className: 'label', textContent: r.booking_code });
                    const value = Object.assign(document.createElement('div'), {
                        className: 'control',
                        textContent: `${r.full_name} · ${r.ticket_category} × ${r.quantity} · ${r.confirmed_at ? 'confirmed' : 'waiting for confirmation'}`,
                    });
                    row.append(label, value);
                    return row;
                }));
            }

            async function show(session) {
                $('login').hidden = !!session;
                $('list').hidden = !session;
                if (channel) { await db.removeChannel(channel); channel = null; }
                if (!session) return;
                await render();
                channel = db.channel('registrations')
                    .on('postgres_changes', { event: '*', schema: 'public', table: 'registrations' }, render)
                    .subscribe();
            }

            $('login').addEventListener('submit', async (e) => {
                e.preventDefault();
                const { error } = await db.auth.signInWithPassword({ email: $('email').value, password: $('password').value });
                $('login-error').hidden = !error;
                $('login-error').textContent = error?.message ?? '';
            });
            $('logout').addEventListener('click', () => db.auth.signOut());

            // Deferred: supabase-js deadlocks if its own methods are awaited inside this callback.
            db.auth.onAuthStateChange((event, session) => {
                if (['INITIAL_SESSION', 'SIGNED_IN', 'SIGNED_OUT'].includes(event)) setTimeout(() => show(session), 0);
            });
        </script>
    @endunless
@endsection
