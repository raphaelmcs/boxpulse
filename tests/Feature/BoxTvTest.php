<?php

namespace Tests\Feature;

use App\Models\User;
use App\Tenancy\CurrentBox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithSessions;
use Tests\TestCase;

class BoxTvTest extends TestCase
{
    use InteractsWithSessions, RefreshDatabase;

    private function grant(User $admin): string
    {
        $this->actingAs($admin)->post(route('box.tv.rotate'))->assertSessionHasNoErrors()->assertRedirect(route('box.settings'));

        return $admin->box()->firstOrFail()->tv_access_token;
    }

    private function tv(string $token, array $headers = []): TestResponse
    {
        return $this->getJson(route('box.tv.state'), ['Authorization' => 'Bearer '.$token, ...$headers]);
    }

    public function test_admin_can_create_copy_and_rotate_an_encrypted_unique_link(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($admin)->get(route('box.settings'))->assertOk()->assertSee('TV do Box')->assertSee('Gerar link da TV');
        $old = $this->grant($admin);
        $different = $this->grant($other);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $old);
        $this->assertNotSame($old, $different);
        $box = $admin->box()->firstOrFail();
        $this->assertSame(hash('sha256', $old), $box->tv_access_hash);
        $this->assertNotSame($old, $box->getRawOriginal('tv_access_token'));
        $this->assertArrayNotHasKey('tv_access_token', $box->toArray());
        $this->assertArrayNotHasKey('tv_access_hash', $box->toArray());
        $settings = $this->actingAs($admin)->get(route('box.settings'))->assertOk()
            ->assertSee('Copiar link')->assertSee('Abrir TV')->assertSee('Gerar novo link')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertTrue(str_contains($settings->getContent(), route('box.tv.open').'#'.$old));
        $this->assertFalse(str_contains($settings->getContent(), $different));
        $this->post(route('box.tv.rotate'))->assertSessionHasErrors('confirmation');
        $this->tv($old)->assertOk();
        $this->post(route('box.tv.rotate'), ['confirmation' => '1', 'box_id' => $other->box_id])->assertSessionHasNoErrors();
        $new = $admin->box()->firstOrFail()->tv_access_token;
        $this->assertNotSame($old, $new);
        $this->tv($old)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->tv($new)->assertOk();
        $this->tv($different)->assertOk()->assertJsonPath('box.name', $other->box->name);
    }

    public function test_landing_is_cookie_free_and_bearer_authentication_is_limited_to_public_gets(): void
    {
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        [$workout, $state] = $this->sessionFor($admin);
        $this->app['auth']->forgetGuards();
        $this->get(route('box.tv.open'))->assertOk()->assertSee('Aguardando o coach iniciar a aula')
            ->assertSee('data-view="box-tv"', false)->assertDontSee('Painel do coach')->assertDontSee('data-command-url', false)
            ->assertDontSee($token)->assertHeaderMissing('Set-Cookie')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->getJson(route('box.tv.state', ['token' => $token]))->assertNotFound();
        $this->tv(str_repeat('9', 64))->assertNotFound();
        $this->tv('malformado')->assertNotFound();
        $this->tv($token)->assertOk()->assertHeaderMissing('Set-Cookie')->assertJsonPath('status', 'waiting');
        $authorization = ['Authorization' => 'Bearer '.$token];
        $this->getJson(route('box.tv.presence'), $authorization)->assertUnauthorized();
        $this->getJson(route('sessions.state', $state['id']), $authorization)->assertUnauthorized();
        $this->getJson(route('workouts.edit', $workout), $authorization)->assertUnauthorized();
        $this->postJson(route('sessions.commands', $state['id']), ['action' => 'start'], $authorization)->assertUnauthorized();
        $this->postJson(route('sessions.lease', $state['id']), [], $authorization)->assertUnauthorized();
        $this->postJson(route('box.tv.rotate'), ['confirmation' => '1'], $authorization)->assertUnauthorized();
        $this->postJson(route('box.tv.state'), [], $authorization)->assertMethodNotAllowed();
        $this->assertDatabaseCount('workout_sessions', 1);
        $this->assertDatabaseCount('session_commands', 0);
        $this->assertFalse(auth()->check());
    }

    public function test_coach_cannot_manage_a_public_tv_link_or_see_its_presence(): void
    {
        $admin = User::factory()->create();
        $this->grant($admin);
        $coach = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        $this->actingAs($coach)->get(route('box.settings'))->assertForbidden();
        $this->post(route('box.tv.rotate'), ['confirmation' => '1'])->assertForbidden();
        $this->getJson(route('box.tv.presence'))->assertForbidden();
    }

    public function test_boxes_never_share_snapshots_or_logos_and_public_data_excludes_control_metadata(): void
    {
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->grant($admin);
        $otherToken = $this->grant($other);
        $path = "boxes/{$admin->box_id}/logo.png";
        $otherPath = "boxes/{$other->box_id}/other.png";
        foreach ([$path, $otherPath] as $file) {
            Storage::disk('public')->put($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jFJkAAAAASUVORK5CYII='));
        }
        $admin->box()->firstOrFail()->update(['name' => 'Box Azul', 'logo_path' => $path, 'primary_color' => '#334455', 'timezone' => 'Europe/Lisbon']);
        $other->box()->firstOrFail()->update(['name' => 'Box Laranja', 'logo_path' => $otherPath]);
        $input = [...$this->workoutInput(), 'title' => 'Aula Azul'];
        $input['blocks'][0]['load_entries'] = [['equipment' => 'Dumbbell', 'rx' => '22 / 16', 'unit' => 'kg']];
        $input['blocks'][0]['text_style'] = ['title' => ['font_weight' => 'bold', 'text_color' => '#FACC15']];
        [, $session] = $this->sessionFor($admin, $input);
        $this->command($session, 'start')->assertOk();
        $response = $this->tv($token)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('box.name', 'Box Azul')
            ->assertJsonPath('box.timezone', 'Europe/Lisbon')->assertJsonPath('box.logo_version', hash('sha256', $path))
            ->assertJsonPath('data.title', 'Aula Azul')->assertJsonPath('data.timers.0.state', 'preparing')
            ->assertJsonPath('data.timers.0.load_entries.0.rx', '22 / 16')->assertJsonPath('data.timers.0.text_style.title.text_color', '#FACC15')
            ->assertJsonMissingPath('data.source')->assertJsonMissingPath('data.can_control')->assertJsonMissingPath('data.controller_client_id')
            ->assertJsonMissingPath('box.head_coach_name')->assertJsonMissingPath('box.id')->assertDontSee($token)->assertDontSee($path);
        $this->assertStringContainsString('--box-primary:#334455', $response->json('box.theme'));
        $this->tv($otherToken)->assertOk()->assertJsonPath('status', 'waiting')->assertJsonPath('data', null)->assertDontSee('Aula Azul');
        $own = $this->get(route('box.tv.logo', ['box_id' => $other->box_id]), ['Authorization' => 'Bearer '.$token])
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(Storage::disk('public')->path($path), $own->baseResponse->getFile()->getPathname());
        $this->get(route('box.tv.logo'), ['Authorization' => 'Bearer '.$otherToken])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('box.tv.logo'))->assertNotFound();
        $admin->box()->firstOrFail()->update(['logo_path' => $otherPath]);
        $this->get(route('box.tv.logo'), ['Authorization' => 'Bearer '.$token])->assertNotFound();
        $this->assertNull(app(CurrentBox::class)->id());
    }

    public function test_tv_tracks_authoritative_states_and_returns_to_waiting_after_a_class(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $input = $this->workoutInput('crossfit', 'full');
        $input['blocks'][0] = ['type' => 'warmup', 'title' => 'Intervalos', 'timer_type' => 'tabata', 'timer_settings' => ['work_seconds' => 2, 'rest_seconds' => 2, 'rounds' => 2]];
        [, $state] = $this->sessionFor($admin, $input, ['preparation_seconds' => 1]);
        $waiting = $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting')->assertJsonPath('data', null);
        $this->tv($token, ['If-None-Match' => $waiting->headers->get('ETag')])->assertStatus(304)->assertHeader('X-Server-Time-Ms', (string) now()->getTimestampMs());
        $state = $this->command($state, 'start')->assertOk()->json('data');
        $this->tv($token)->assertOk()->assertJsonPath('data.timers.0.state', 'preparing');
        $this->travel(1)->seconds();
        $state = $this->tv($token)->assertOk()->assertJsonPath('data.timers.0.state', 'running')->json('data') + ['controller_client_id' => $state['controller_client_id']];
        $state = $this->command($state, 'pause')->assertOk()->json('data');
        $this->tv($token)->assertOk()->assertJsonPath('data.timers.0.state', 'paused');
        $state = $this->command($state, 'resume')->assertOk()->json('data');
        $this->travel(2)->seconds();
        $this->tv($token)->assertOk()->assertJsonPath('data.timers.0.config.segments.1.phase', 'rest');
        $this->travel(4)->seconds();
        $ended = $this->tv($token)->assertOk()->assertJsonPath('data.timers.0.state', 'completed');
        $this->tv($token, ['If-None-Match' => $ended->headers->get('ETag')])->assertStatus(304);
        $state = $this->postJson(route('sessions.lease', $state['id']), ['client_id' => $state['controller_client_id']])->assertOk()->json('data');
        $state = $this->command($state, 'next')->assertOk()->json('data');
        $this->tv($token)->assertOk()->assertJsonPath('data.current_position', 1);
        $this->command($this->completeLastStage($state), 'finish')->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'ended')->assertJsonPath('data', null);
        $this->travel(9)->seconds();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting')->assertJsonPath('data', null);
        $this->assertDatabaseCount('session_commands', 7);
        $this->assertDatabaseCount('workout_sessions', 1);
    }

    public function test_coach_can_show_standby_before_start_and_leave_with_the_current_timer(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $coach = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        $input = $this->workoutInput('hyrox', 'full');
        $input['blocks'][0] = ['type' => 'warmup', 'title' => 'Mobilidade', 'timer_type' => 'countdown', 'duration_seconds' => 3];
        [, $state] = $this->sessionFor($coach, $input, ['preparation_seconds' => 0, 'auto_advance' => 1]);

        $waiting = $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting');
        $standby = $this->command($state, 'show_standby')->assertOk()
            ->assertJsonPath('data.tv_standby', true)->assertJsonPath('data.current_position', 0)
            ->assertJsonPath('data.timers.0.state', 'idle')->assertJsonPath('data.started_at', null)->json('data');
        $screen = $this->tv($token, ['If-None-Match' => $waiting->headers->get('ETag')])->assertOk()
            ->assertJsonPath('status', 'standby')->assertJsonPath('data.id', $state['id'])
            ->assertJsonPath('data.timers.1.block_type', 'skill')->assertJsonPath('data.timers.1.description', 'Prática com barra vazia');
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby');
        $this->tv($token, ['If-None-Match' => $screen->headers->get('ETag')])->assertStatus(304);
        $this->get(route('sessions.tv', $state['id']))->assertOk()->assertSee('data-tv-standby="true"', false)
            ->assertDontSee('data-session-command', false);

        $this->command($standby, 'start')->assertOk()->assertJsonPath('data.tv_standby', true);
        $this->travel(4)->seconds();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data.current_position', 1)
            ->assertJsonPath('data.timers.0.state', 'completed')->assertJsonPath('data.timers.1.state', 'running');
        $running = $this->getJson(route('sessions.state', $state['id']))->assertOk()->json('data');
        $this->command($running, 'show_workout')->assertOk()->assertJsonPath('data.tv_standby', false)
            ->assertJsonPath('data.current_position', 1)->assertJsonPath('data.timers.1', $running['timers'][1]);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('data.current_position', 1);
        $this->assertDatabaseCount('workout_sessions', 1);
    }

    public function test_only_manual_changes_end_standby_and_the_box_has_one_standby_session(): void
    {
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        [, $first] = $this->sessionFor($admin);
        $commandId = fake()->uuid();
        $this->command($first, 'show_standby', ['command_id' => $commandId])->assertOk();
        [, $second] = $this->sessionFor($admin, $this->workoutInput('functional'));
        $second = $this->command($second, 'show_standby')->assertOk()->json('data');
        $this->command($first, 'show_standby', ['command_id' => $commandId])->assertOk()->assertJsonPath('data.tv_standby', false);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data.id', $second['id']);
        $started = $this->command($second, 'start')->assertOk()->assertJsonPath('data.tv_standby', true)->json('data');
        $paused = $this->command($started, 'pause')->assertOk()->assertJsonPath('data.tv_standby', true)->json('data');
        $this->command($this->completeLastStage($paused), 'finish')->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.tv_standby', true);

        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data.status', 'completed');
        $lease = $this->postJson(route('sessions.lease', $second['id']), ['client_id' => fake()->uuid()])->assertOk()->json('data');
        $this->command($lease, 'start')->assertConflict();
        $this->command($lease, 'show_workout')->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.tv_standby', false)->assertJsonPath('data.controller_lease_expires_at_ms', null);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'ended');
    }

    public function test_other_boxes_and_read_only_coaches_cannot_change_or_read_a_foreign_standby(): void
    {
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        [, $state] = $this->sessionFor($admin);
        $reader = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        $this->actingAs($reader);
        $this->command($state, 'show_standby')->assertForbidden();
        $this->actingAs($admin);
        $this->command($state, 'show_standby')->assertOk();

        $otherToken = $this->grant(User::factory()->create());
        $this->command($state, 'show_workout')->assertNotFound();
        $this->tv($otherToken)->assertOk()->assertJsonPath('status', 'waiting')->assertJsonPath('data', null);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data.tv_standby', true);
        $this->get(route('box.tv.open'))->assertOk()->assertDontSee('data-session-command', false);
    }

    public function test_coach_can_toggle_box_standby_on_an_empty_day_and_reload_both_screens(): void
    {
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $coach = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        $this->actingAs($coach)->get(route('coach.today'))->assertOk()
            ->assertSee('Nenhuma aula programada para hoje')->assertSee('Exibir tela de espera');
        $waiting = $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting');

        $this->putJson(route('coach.tv-standby.update'), ['active' => true])->assertOk()->assertExactJson(['active' => true]);
        $this->get(route('coach.today'))->assertOk()->assertSee('Sair da tela de espera');
        $this->getJson(route('coach.tv-standby.show'))->assertOk()->assertExactJson(['active' => true]);
        $standby = $this->tv($token, ['If-None-Match' => $waiting->headers->get('ETag')])->assertOk()
            ->assertJsonPath('status', 'standby')->assertJsonPath('data', null)
            ->assertJsonPath('box.name', $admin->box->name)->assertJsonPath('box.logo_version', null);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data', null);
        $this->tv($token, ['If-None-Match' => $standby->headers->get('ETag')])->assertStatus(304);

        $this->putJson(route('coach.tv-standby.update'), ['active' => false])->assertOk()->assertExactJson(['active' => false]);
        $this->tv($token, ['If-None-Match' => $standby->headers->get('ETag')])->assertOk()->assertJsonPath('status', 'waiting');
        $this->assertDatabaseCount('workout_sessions', 0);
        $this->assertDatabaseCount('session_commands', 0);
    }

    public function test_box_standby_leaves_prepared_and_running_sessions_intact(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $input = $this->workoutInput('crossfit', 'full');
        $input['blocks'][0] = ['type' => 'warmup', 'title' => 'Mobilidade', 'timer_type' => 'countdown', 'duration_seconds' => 3];
        $scheduled = $this->createWorkoutFor($admin, [...$input, 'scheduled_for' => now($admin->box->timezone)->toDateString()]);
        $this->get(route('coach.today'))->assertOk()->assertSee($scheduled->title)->assertSee('Preparar aula');
        $this->putJson(route('coach.tv-standby.update'), ['active' => true])->assertOk();
        $this->assertDatabaseCount('workout_sessions', 0);

        [, $state] = $this->sessionFor($admin, $input, ['preparation_seconds' => 0, 'auto_advance' => 1]);
        $this->assertNull($state['started_at']);
        $this->assertFalse($state['tv_standby']);
        $this->get(route('sessions.tv', $state['id']))->assertOk()->assertSee('data-tv-standby="true"', false);
        $this->putJson(route('coach.tv-standby.update'), ['active' => false])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting');
        $this->putJson(route('coach.tv-standby.update'), ['active' => true])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data', null);

        $this->command($state, 'start')->assertOk()->assertJsonPath('data.box.tv_standby', true);
        $this->travel(4)->seconds();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data', null);
        $this->assertDatabaseHas('workout_sessions', ['id' => $state['id'], 'status' => 'active', 'current_position' => 1]);
        $running = $this->getJson(route('sessions.state', $state['id']))->assertOk()
            ->assertJsonPath('data.timers.1.state', 'running')->json('data');
        $this->command($running, 'show_workout')->assertOk()->assertJsonPath('data.box.tv_standby', false)
            ->assertJsonPath('data.timers.1', $running['timers'][1]);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('data.current_position', 1);

        $running = $this->getJson(route('sessions.state', $state['id']))->assertOk()->json('data');
        $this->command($running, 'show_standby')->assertOk();
        $this->getJson(route('coach.tv-standby.show'))->assertOk()->assertExactJson(['active' => true]);
        $this->putJson(route('coach.tv-standby.update'), ['active' => true])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data.id', $state['id']);
        $this->putJson(route('coach.tv-standby.update'), ['active' => false])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('data.tv_standby', false);
    }

    public function test_completed_class_can_show_box_standby_and_return_to_the_next_class_without_reopening(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $coach = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        [, $state] = $this->sessionFor($coach, $this->workoutInput('hyrox', 'full'));
        $state = $this->command($state, 'start')->assertOk()->json('data');
        $finished = $this->command($this->completeLastStage($state), 'finish')->assertOk()->json('data');
        $this->tv($token)->assertOk()->assertJsonPath('status', 'ended')->assertJsonPath('data', null);
        $this->get(route('sessions.control', $finished['id']))->assertOk()->assertSee('Aula encerrada')
            ->assertSee('Exibir tela de espera')->assertSee('Iniciar nova aula');
        $this->get(route('sessions.summary', $finished['id']))->assertOk()
            ->assertSee('Aula concluída')->assertSee('Exibir tela de espera');

        $this->putJson(route('coach.tv-standby.update'), ['active' => true])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data', null)->assertDontSee('Snatch livre');
        $this->getJson(route('sessions.state', $finished['id']))->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.version', $finished['version'])
            ->assertJsonPath('data.finished_at', $finished['finished_at'])->assertJsonPath('data.timers', $finished['timers']);
        $this->assertDatabaseCount('workout_sessions', 1);

        [, $next] = $this->sessionFor($coach);
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby')->assertJsonPath('data', null);
        $this->get(route('coach.today'))->assertOk()->assertSee('Sair da tela de espera');
        $this->putJson(route('coach.tv-standby.update'), ['active' => false])->assertOk();
        $this->command($next, 'start')->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('data.id', $next['id']);
        $this->assertDatabaseHas('workout_sessions', ['id' => $finished['id'], 'status' => 'completed', 'version' => $finished['version']]);
    }

    public function test_explicitly_selected_completed_class_takes_precedence_with_its_skill_and_preserves_history(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 01:30:00', 'UTC'));
        $admin = User::factory()->create();
        $admin->box()->firstOrFail()->update(['timezone' => 'America/Sao_Paulo']);
        $token = $this->grant($admin);
        $coach = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'coach']);
        [, $state] = $this->sessionFor($coach, [...$this->workoutInput('crossfit', 'full'), 'scheduled_for' => '2026-12-01']);
        $started = $this->command($state, 'start')->assertOk()->json('data');
        $finished = $this->command($this->completeLastStage($started), 'finish')->assertOk()->json('data');
        $url = route('coach.tv-standby.update');
        $payload = ['active' => true, 'session_id' => $finished['id']];

        $ended = $this->tv($token)->assertOk()->assertJsonPath('status', 'ended');
        $reader = User::factory()->create(['box_id' => $coach->box_id, 'role' => 'coach']);
        $this->actingAs($reader)->putJson($url, $payload)->assertForbidden();
        $this->actingAs(User::factory()->create())->putJson($url, $payload)->assertNotFound();
        $this->actingAs($coach)->putJson($url, $payload)->assertOk()->assertExactJson(['active' => true]);
        $standby = $this->tv($token, ['If-None-Match' => $ended->headers->get('ETag')])->assertOk()
            ->assertJsonPath('status', 'standby')->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.timers.1.block_type', 'skill')->assertJsonPath('data.timers.1.title', 'Snatch livre');
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby');
        $this->tv($token, ['If-None-Match' => $standby->headers->get('ETag')])->assertStatus(304);
        $this->get(route('sessions.control', $finished['id']))->assertOk()->assertSee('Sair da tela de espera');

        $this->putJson($url, ['active' => false])->assertOk()->assertExactJson(['active' => false]);
        $this->tv($token, ['If-None-Match' => $standby->headers->get('ETag')])->assertOk()->assertJsonPath('status', 'ended');
        $this->getJson(route('sessions.state', $finished['id']))->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.tv_standby', false)
            ->assertJsonPath('data.started_at', $finished['started_at'])->assertJsonPath('data.finished_at', $finished['finished_at'])
            ->assertJsonPath('data.current_position', $finished['current_position'])->assertJsonPath('data.timers', $finished['timers']);
        $this->assertDatabaseCount('workout_sessions', 1);
        $this->assertDatabaseCount('session_commands', 5);
    }

    public function test_standby_from_completed_class_also_reaches_a_tv_open_on_another_ended_class_of_the_box(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 15:00:00', 'UTC'));
        $coach = User::factory()->create(['role' => 'coach']);
        [, $previous] = $this->sessionFor($coach);
        $this->command($this->completeLastStage($previous), 'finish')->assertOk();
        [, $selected] = $this->sessionFor($coach, [...$this->workoutInput('crossfit', 'full'), 'scheduled_for' => '2026-12-02']);
        $this->command($this->completeLastStage($selected), 'finish')->assertOk();
        $stateUrl = route('sessions.state', $previous['id']);
        $this->getJson($stateUrl)->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.box.tv_standby', false);

        $url = route('coach.tv-standby.update');
        $this->putJson($url, ['active' => true, 'session_id' => $selected['id']])->assertOk()->assertExactJson(['active' => true]);
        $this->getJson($stateUrl)->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.box.tv_standby', true)->assertJsonPath('data.box.standby_technique.title', 'Snatch livre');

        $this->putJson($url, ['active' => false])->assertOk()->assertExactJson(['active' => false]);
        $this->getJson($stateUrl)->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.box.tv_standby', false)->assertJsonPath('data.box.standby_technique', null);
    }

    public function test_returning_to_the_current_workout_clears_standby_selected_after_a_previous_class(): void
    {
        $this->freezeTime();
        $coach = User::factory()->create(['role' => 'coach']);
        [, $previous] = $this->sessionFor($coach, $this->workoutInput('crossfit', 'full'));
        $this->command($this->completeLastStage($previous), 'finish')->assertOk();
        [, $current] = $this->sessionFor($coach);
        $running = $this->command($current, 'start')->assertOk()->json('data');
        $this->putJson(route('coach.tv-standby.update'), ['active' => true, 'session_id' => $previous['id']])
            ->assertOk()->assertExactJson(['active' => true]);

        $this->command($running, 'show_workout')->assertOk()->assertJsonPath('data.id', $current['id'])
            ->assertJsonPath('data.box.tv_standby', false)->assertJsonPath('data.box.standby_technique', null)
            ->assertJsonPath('data.started_at', $running['started_at'])->assertJsonPath('data.timers.0.state', $running['timers'][0]['state']);
        $this->assertDatabaseHas('workout_sessions', ['id' => $previous['id'], 'status' => 'completed', 'tv_standby' => null]);
    }

    public function test_box_standby_controls_require_an_authorized_user_and_ignore_foreign_box_ids(): void
    {
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $foreign = User::factory()->create();
        $otherToken = $this->grant($foreign);
        $this->actingAs($admin)->putJson(route('coach.tv-standby.update'), ['active' => true, 'box_id' => $foreign->box_id])
            ->assertOk()->assertExactJson(['active' => true]);
        $this->tv($otherToken)->assertOk()->assertJsonPath('status', 'waiting');
        $this->actingAs($foreign)->putJson(route('coach.tv-standby.update'), ['active' => false, 'box_id' => $admin->box_id])->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby');

        $unauthorized = User::factory()->create(['box_id' => $admin->box_id, 'role' => 'viewer']);
        $this->actingAs($unauthorized)->getJson(route('coach.tv-standby.show'))->assertForbidden();
        $this->putJson(route('coach.tv-standby.update'), ['active' => false])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $bearer = ['Authorization' => 'Bearer '.$token];
        $this->getJson(route('coach.tv-standby.show'), $bearer)->assertUnauthorized();
        $this->putJson(route('coach.tv-standby.update'), ['active' => false], $bearer)->assertUnauthorized();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'standby');
    }

    public function test_presence_requires_a_successful_poll_and_expires_or_resets_on_rotation(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        $token = $this->grant($admin);
        $this->get(route('box.tv.open'))->assertOk();
        $this->getJson(route('box.tv.presence'))->assertExactJson(['online' => false, 'last_seen_at' => null]);
        $this->tv($token)->assertOk();
        $this->getJson(route('box.tv.presence'))->assertJsonPath('online', true)->assertJsonPath('last_seen_at', now($admin->box->timezone)->format('d/m H:i:s'));
        $this->travel(26)->seconds();
        $this->getJson(route('box.tv.presence'))->assertJsonPath('online', false);
        $this->tv($token)->assertOk();
        $this->getJson(route('box.tv.presence'))->assertJsonPath('online', true);
        $this->post(route('box.tv.rotate'), ['confirmation' => '1'])->assertSessionHasNoErrors();
        $this->getJson(route('box.tv.presence'))->assertExactJson(['online' => false, 'last_seen_at' => null]);
    }

    public function test_latest_started_class_is_selected_and_older_class_does_not_reappear_after_it_finishes(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 15:00:00', 'UTC'));
        $admin = User::factory()->create();
        [, $old] = $this->sessionFor($admin, [...$this->workoutInput(), 'title' => 'Aula anterior']);
        $this->command($old, 'start')->assertOk();
        $token = $this->grant($admin);
        $this->travel(1)->seconds();

        [, $latest] = $this->sessionFor($admin, [...$this->workoutInput(), 'title' => 'Aula mais recente']);
        $this->tv($token)->assertOk()->assertJsonPath('data.title', 'Aula anterior');
        $latest = $this->command($latest, 'start')->assertOk()->json('data');
        $this->tv($token)->assertOk()->assertJsonPath('data.title', 'Aula mais recente');
        $this->command($this->completeLastStage($latest), 'finish')->assertOk();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'ended')->assertJsonPath('data', null);
        $this->travel(9)->seconds();
        $this->tv($token)->assertOk()->assertJsonPath('status', 'waiting')->assertJsonPath('data', null);
        $this->assertDatabaseHas('workout_sessions', ['id' => $old['id'], 'status' => 'active']);
    }
}
