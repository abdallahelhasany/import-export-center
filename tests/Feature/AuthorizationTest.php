<?php

namespace Tests\Feature;

use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsImports;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use BuildsImports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_users_only_see_and_open_their_own_runs_while_admins_see_all(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(3), 'owners-file.csv'), $owner);
        $this->drain($run);

        $this->actingAs($other)->get('/imports')->assertOk()->assertDontSee('owners-file.csv');
        $this->actingAs($other)->get(route('imports.show', $run))->assertForbidden();
        $this->actingAs($other)->getJson(route('imports.progress', $run))->assertForbidden();
        $this->actingAs($other)->get(route('imports.errors', $run))->assertForbidden();
        $this->actingAs($other)->delete(route('imports.destroy', $run))->assertForbidden();

        $this->actingAs($owner)->get(route('imports.show', $run))->assertOk();
        $this->actingAs($admin)->get('/imports')->assertOk()->assertSee('owners-file.csv');
        $this->actingAs($admin)->get(route('imports.show', $run))->assertOk();
    }

    public function test_a_draft_can_only_be_mapped_and_started_by_its_owner(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->actingAs($owner)->post('/imports', ['file' => $this->csvFile($this->productRows(2))]);
        $run = ImportRun::query()->firstOrFail();

        $this->actingAs($admin)->get(route('imports.mapping', $run))->assertForbidden();
        $this->actingAs($admin)->post(route('imports.start', $run), ['mapping' => $this->defaultMapping(), 'batch_size' => 25])->assertForbidden();
        $this->assertSame('draft', $run->fresh()->status);
    }

    public function test_other_users_cannot_resume_someone_elses_failed_run(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $run = $this->queuedRun($this->csvFile($this->productRows(3)), $owner);
        $run->forceFill(['status' => 'failed'])->save();

        $this->actingAs($other)->post(route('imports.resume', $run))->assertForbidden();
        $this->actingAs($owner)->post(route('imports.resume', $run))->assertRedirect();
    }

    public function test_login_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'me@example.test']);

        $this->post('/login', ['email' => 'me@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'me@example.test', 'password' => 'password'])->assertRedirect(route('imports.index'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}
