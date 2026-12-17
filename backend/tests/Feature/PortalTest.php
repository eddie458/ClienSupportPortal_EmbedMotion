<?php

namespace Tests\Feature;

use App\Jobs\SendPortalMail;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;
    private Project $sameOrg;
    private Project $otherOrg;
    private User $client;
    private User $shared;
    private User $manager;
    private User $developer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $org = Organization::create(['name' => 'First']);
        $other = Organization::create(['name' => 'Second']);
        $this->project = $this->project($org, 'APP');
        $this->sameOrg = $this->project($org, 'OTHER');
        $this->otherOrg = $this->project($other, 'EXT');
        $this->client = $this->user('client', 'individual');
        $this->shared = $this->user('client', 'shared');
        $this->manager = $this->user('internal', role: 'project_manager');
        $this->developer = $this->user('internal', role: 'developer');
        $this->admin = $this->user('internal', role: 'administrator');

        foreach ([$this->client, $this->shared, $this->manager, $this->developer] as $user) {
            $user->projects()->attach($this->project);
            $user->organizations()->attach($org);
        }
        config(['portal.uploads_root' => sys_get_temp_dir().'/portal-tests/'.Str::uuid()]);
    }

    public function test_session_login_language_and_logout(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/auth/session')->assertJsonPath('user', null)->assertJsonStructure(['csrf']);
        $this->postJson('/api/v1/auth/login', ['login' => $this->client->username, 'password' => 'incorrect'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->postJson('/api/v1/auth/login', ['login' => $this->client->username, 'password' => 'test-password-value'])
            ->assertOk()->assertJsonPath('user.preferred_locale', 'es')->assertJsonMissingPath('user.email');
        $this->patchJson('/api/v1/auth/locale', ['locale' => 'en'])->assertJsonPath('user.preferred_locale', 'en');
        $this->assertSame('en', $this->client->fresh()->preferred_locale);
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->actingAs($this->shared)->patchJson('/api/v1/auth/locale', ['locale' => 'en'])
            ->assertJsonPath('user.preferred_locale', 'es');
        $this->assertSame('es', $this->shared->fresh()->preferred_locale);
    }

    public function test_project_and_organization_isolation_covers_ticket_endpoints(): void
    {
        $same = $this->submit($this->admin, $this->sameOrg)['id'];
        $other = $this->submit($this->admin, $this->otherOrg)['id'];

        $this->actingAs($this->client)->getJson('/api/v1/projects')->assertJsonCount(1);
        foreach ([$same, $other] as $id) {
            $base = '/api/v1/tickets/'.$id;
            $this->getJson($base)->assertForbidden();
            $this->getJson($base.'/comments')->assertForbidden();
            $this->getJson($base.'/history')->assertForbidden();
            $this->postJson($base.'/comments', ['body' => 'Hello'])->assertForbidden();
            $this->postJson($base.'/status', ['status' => 'closed'])->assertForbidden();
            $this->postJson($base.'/assignments', ['user_id' => $this->developer->id])->assertForbidden();
        }
        $this->postJson('/api/v1/tickets', $this->bugReport($this->otherOrg))->assertForbidden();
        $this->getJson('/api/v1/tickets')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/admin/organizations')->assertForbidden();

        $this->client->projects()->attach([$this->sameOrg->id, $this->otherOrg->id]);
        $this->getJson('/api/v1/tickets/'.$same)->assertOk();
        $this->getJson('/api/v1/tickets/'.$other)->assertForbidden();
        $this->getJson('/api/v1/tickets')->assertJsonPath('total', 1);
    }

    public function test_bug_report_validates_required_fields_and_rejects_other_types(): void
    {
        $this->actingAs($this->client)->postJson('/api/v1/tickets', ['project_id' => $this->project->id])
            ->assertUnprocessable()->assertJsonValidationErrors([
                'title', 'description', 'steps_to_reproduce', 'actual_result', 'expected_result',
            ]);

        foreach (['question', 'change'] as $type) {
            $this->postJson('/api/v1/tickets', $this->bugReport($this->project) + ['request_type' => $type])
                ->assertUnprocessable()->assertJsonValidationErrors('request_type');
        }

        $this->assertDatabaseCount('tickets', 0);
        $report = $this->bugReport($this->project) + [
            'frequency' => 'always',
            'affected_area' => 'Report export',
            'affected_version' => '2.4.1',
            'reported_environment' => 'QA workstation',
            'impact' => 'Cannot send the daily report.',
        ];
        $created = $this->post('/api/v1/tickets', $report + ['files' => [$this->textFile('export.log')]],
            ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('request_type', 'problem')->assertJsonPath('status', 'submitted')
            ->assertJsonPath('title', $report['title'])->assertJsonPath('attachments.0.original_name', 'export.log');

        $detail = $this->getJson('/api/v1/tickets/'.$created->json('id'))->assertOk();
        foreach (array_diff_key($report, array_flip(['project_id', 'title', 'description'])) as $field => $value) {
            $detail->assertJsonPath('additional_details.'.$field, $value);
        }
    }

    public function test_bug_with_unknown_steps_requires_known_conditions(): void
    {
        $report = $this->bugReport($this->project);
        $this->actingAs($this->client)->postJson('/api/v1/tickets', $report + ['reproduction_unknown' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['steps_to_reproduce', 'reproduction_conditions']);

        unset($report['steps_to_reproduce']);
        $report += ['reproduction_unknown' => '1', 'reproduction_conditions' => 'The export ran overnight.'];
        $this->post('/api/v1/tickets', $report, ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('additional_details.reproduction_conditions', 'The export ran overnight.')
            ->assertJsonMissingPath('additional_details.steps_to_reproduce');
    }

    public function test_historical_requests_keep_their_original_types_and_details(): void
    {
        foreach (['question', 'change'] as $type) {
            $id = $this->submit($this->client, $this->project)['id'];
            Ticket::findOrFail($id)->update([
                'request_type' => $type,
                'additional_details' => ['intent' => 'Original context', 'expected' => 'Original expectation'],
            ]);
            $this->getJson('/api/v1/tickets/'.$id)->assertOk()
                ->assertJsonPath('request_type', $type)
                ->assertJsonPath('additional_details.intent', 'Original context')
                ->assertJsonPath('additional_details.expected', 'Original expectation');
        }
    }

    public function test_private_notes_evidence_and_activity_are_hidden_from_clients(): void
    {
        $created = $this->submit($this->shared, $this->project);
        $base = '/api/v1/tickets/'.$created['id'];
        $this->actingAs($this->developer)->post($base.'/comments', [
            'body' => 'Internal investigation', 'visibility' => 'internal', 'files' => [$this->textFile('note.log')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('comments.0.visibility', 'internal');
        $id = DB::table('ticket_attachments')->where('visibility', 'internal')->value('id');
        $this->get('/api/v1/attachments/'.$id.'/download')->assertOk()->assertDownload('note.log');

        $this->postJson($base.'/comments', ['body' => 'Public update'])->assertCreated();

        $this->actingAs($this->shared)->getJson($base)->assertOk()
            ->assertJsonCount(1, 'comments')->assertJsonPath('comments.0.body', 'Public update')
            ->assertJsonCount(0, 'attachments')->assertJsonCount(1, 'history')
            ->assertJsonMissingPath('priority')->assertJsonMissingPath('environment');
        $this->getJson($base.'/comments')->assertJsonCount(1);
        $this->get('/api/v1/attachments/'.$id.'/download')->assertNotFound();
        $this->postJson($base.'/comments', ['body' => 'Client message', 'visibility' => 'internal'])->assertForbidden();
        $this->postJson($base.'/comments', ['body' => 'Thanks', 'reporter_display_name' => 'Maria'])->assertCreated()
            ->assertJsonPath('comments.1.author_display_name', 'Maria');
        $this->assertDatabaseHas('ticket_comments', ['author_id' => $this->shared->id, 'author_display_name' => 'Maria']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $this->shared->id, 'event' => 'internal_note']);
        Queue::assertNotPushed(SendPortalMail::class, fn (SendPortalMail $job) =>
            $job->recipient === $this->shared->id && $job->event === 'internal_note');
    }

    public function test_ticket_numbering_priorities_assignments_and_client_resolution(): void
    {
        $first = $this->submit($this->shared, $this->project, ['reporter_display_name' => 'Maria']);
        $second = $this->submit($this->client, $this->project);
        $third = $this->submit($this->admin, $this->otherOrg);
        $this->assertSame('APP-0001', $first['ticket_number']);
        $this->assertSame('APP-0002', $second['ticket_number']);
        $this->assertSame('EXT-0001', $third['ticket_number']);
        $this->assertDatabaseHas('tickets', ['id' => $first['id'], 'reporter_id' => $this->shared->id, 'reporter_display_name' => 'Maria']);
        $base = '/api/v1/tickets/'.$first['id'];

        $this->actingAs($this->developer)->patchJson($base, ['priority' => 'critical'])->assertForbidden();
        $this->postJson($base.'/assignments', ['user_id' => $this->developer->id])->assertForbidden();
        $this->actingAs($this->manager)->postJson($base.'/assignments', ['user_id' => $this->developer->id])
            ->assertOk()->assertJsonPath('assigned_to_user_id', $this->developer->id);
        $this->patchJson($base, ['priority' => 'high', 'tags' => ['Review']])->assertOk()->assertJsonPath('priority', 'high');
        $this->assertDatabaseHas('ticket_assignments', ['assigned_by_user_id' => $this->manager->id, 'assigned_to_user_id' => $this->developer->id]);

        $this->actingAs($this->client)->postJson($base.'/status', ['status' => 'closed'])->assertForbidden();
        $this->actingAs($this->developer)->postJson($base.'/status', ['status' => 'resolved', 'explanation' => 'Investigated'])
            ->assertOk()->assertJsonPath('status', 'resolved');
        $this->actingAs($this->shared)->postJson($base.'/status', ['status' => 'reopened'])->assertOk()
            ->assertJsonPath('status', 'reopened')->assertJsonMissingPath('history.0.explanation');
        $this->assertDatabaseHas('ticket_history', ['from_status' => 'resolved', 'to_status' => 'reopened', 'user_id' => $this->shared->id]);
        $this->assertDatabaseHas('notifications', ['event' => 'reopened', 'user_id' => $this->developer->id]);

        $this->actingAs($this->developer)->postJson($base.'/status', ['status' => 'resolved'])->assertOk();
        $this->actingAs($this->shared)->postJson($base.'/status', ['status' => 'closed'])->assertOk()->assertJsonPath('status', 'closed');
        $this->assertDatabaseHas('ticket_history', ['from_status' => 'resolved', 'to_status' => 'closed', 'user_id' => $this->shared->id]);
    }

    public function test_attachment_validation_and_private_download(): void
    {
        $this->actingAs($this->client)->post('/api/v1/tickets', $this->bugReport($this->project) + [
            'files' => [$this->textFile('mismatch.png')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('files.0');
        $this->assertDatabaseCount('tickets', 0);
        $ticket = $this->submit($this->client, $this->project);
        $this->post('/api/v1/tickets/'.$ticket['id'].'/attachments', ['files' => [$this->textFile('report.txt')]],
            ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(1, 'attachments');

        $file = DB::table('ticket_attachments')->first();
        $this->assertNotSame($file->original_name, basename($file->path));
        $this->assertFileExists(config('portal.uploads_root').'/'.$file->path);
        $this->get('/api/v1/attachments/'.$file->id.'/download')->assertOk()->assertDownload('report.txt')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $stranger = $this->user('client', 'individual');
        $stranger->projects()->attach($this->otherOrg);
        $this->actingAs($stranger)->get('/api/v1/attachments/'.$file->id.'/download')->assertForbidden();
    }

    public function test_invitation_and_password_recovery(): void
    {
        $this->actingAs($this->admin);
        $input = [
            'name' => 'New Client', 'username' => 'new-client', 'email' => 'new@example.test', 'account_type' => 'client',
            'account_mode' => 'shared', 'preferred_locale' => 'en',
            'project_ids' => [$this->project->id, $this->sameOrg->id],
        ];
        $this->postJson('/api/v1/admin/users', $input)->assertUnprocessable()->assertJsonValidationErrors('project_ids');
        $input['project_ids'] = [$this->project->id];
        $id = $this->postJson('/api/v1/admin/users', $input)->assertCreated()->json('id');

        $job = Queue::pushed(SendPortalMail::class)->first(fn (SendPortalMail $job) => $job->event === 'invited');
        parse_str(parse_url($job->actionPath, PHP_URL_QUERY), $params);
        $this->assertDatabaseHas('user_invitations', ['user_id' => $id, 'token' => hash('sha256', $params['token'])]);
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $password = ['password' => 'a-complete-password', 'password_confirmation' => 'a-complete-password'];
        $this->postJson('/api/v1/auth/invitations/accept', $params + $password)->assertNoContent();
        $this->postJson('/api/v1/auth/invitations/accept', $params + $password)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['login' => $input['username'], 'password' => $password['password']])->assertOk();
        $this->putJson('/api/v1/admin/projects/'.$this->sameOrg->id.'/members/new-client', ['member' => true])->assertForbidden();

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->postJson('/api/v1/auth/recovery', ['email' => $input['email']])->assertNoContent();
        $job = Queue::pushed(SendPortalMail::class)->first(fn (SendPortalMail $job) => $job->event === 'reset_password');
        parse_str(parse_url($job->actionPath, PHP_URL_QUERY), $params);
        $replacement = ['password' => 'new-recovery-password', 'password_confirmation' => 'new-recovery-password'];
        $this->postJson('/api/v1/auth/reset', $params + $replacement)->assertNoContent();
        $this->postJson('/api/v1/auth/reset', $params + $replacement)->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['login' => $input['username'], 'password' => $replacement['password']])->assertOk();

        $this->actingAs($this->admin)->putJson('/api/v1/admin/projects/'.$this->sameOrg->id.'/members/new-client', ['member' => true])->assertUnprocessable();
        $this->putJson('/api/v1/admin/projects/'.$this->project->id.'/members/new-client', ['member' => false])->assertUnprocessable();
        $this->assertSame(1, User::findOrFail($id)->projects()->count());
    }

    public function test_email_uses_recipient_locale_and_ticket_link(): void
    {
        $this->client->update(['preferred_locale' => 'en']);
        $ticket = $this->submit($this->client, $this->project);
        (new SendPortalMail($this->client->id, 'created', $ticket['id']))->handle();

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('Request received · APP-0001', $message->getSubject());
        $this->assertStringContainsString('/tickets/'.$ticket['id'], $message->getTextBody());
        $this->assertStringNotContainsString('Cannot export this report', $message->getTextBody());
    }

    public function test_administration_and_manager_scope(): void
    {
        $this->actingAs($this->admin);
        $org = $this->postJson('/api/v1/admin/organizations', ['name' => 'New organization'])
            ->assertCreated()->json('id');
        $projectData = [
            'name' => 'Scope test', 'identifier' => 'scope-test', 'prefix' => 'SCOPE',
            'organization_id' => $org, 'color' => 'purple', 'is_active' => true,
            'developer_priority' => false, 'categories' => ['Import'],
        ];
        $project = $this->postJson('/api/v1/admin/projects', $projectData)->assertCreated()->json('id');
        $this->assertDatabaseHas('ticket_categories', ['project_id' => $project, 'name' => 'Import']);
        $this->patchJson('/api/v1/admin/users/'.$this->developer->id, [
            'email' => 'updated@example.test', 'preferred_locale' => 'en', 'internal_role' => 'project_manager',
        ])->assertNoContent();
        $this->assertDatabaseHas('users', ['id' => $this->developer->id, 'preferred_locale' => 'en', 'internal_role' => 'project_manager']);
        $this->patchJson('/api/v1/admin/users/'.$this->admin->id, ['internal_role' => 'developer'])->assertUnprocessable();

        $this->actingAs($this->manager)->patchJson('/api/v1/admin/projects/'.$project, $projectData)->assertForbidden();
        $this->patchJson('/api/v1/admin/users/'.$this->developer->id, ['name' => 'Changed'])->assertForbidden();
        $this->patchJson('/api/v1/admin/projects/'.$this->project->id, [
            'name' => 'Managed title', 'color' => 'teal', 'is_active' => true, 'developer_priority' => true,
        ])->assertOk();
        $this->assertDatabaseHas('projects', ['id' => $this->project->id, 'name' => 'Managed title', 'developer_priority' => true]);
    }

    private function project(Organization $organization, string $prefix): Project
    {
        return Project::create([
            'prefix' => $prefix, 'name' => $prefix, 'identifier' => strtolower($prefix),
            'organization_id' => $organization->id,
        ]);
    }

    private function user(string $type, ?string $mode = null, ?string $role = null): User
    {
        $name = strtolower(Str::random(12));

        return User::create([
            'name' => $name, 'username' => $name, 'email' => $name.'@example.test',
            'password' => 'test-password-value', 'is_active' => true, 'account_type' => $type,
            'account_mode' => $mode, 'internal_role' => $role,
        ]);
    }

    private function submit(User $actor, Project $project, array $extra = []): array
    {
        return $this->actingAs($actor)->postJson('/api/v1/tickets', $this->bugReport($project) + $extra)
            ->assertCreated()->json();
    }

    private function bugReport(Project $project): array
    {
        return [
            'project_id' => $project->id,
            'title' => 'Export produces an empty file',
            'description' => 'Cannot export this report',
            'steps_to_reproduce' => "Open the report.\nClick Export.",
            'actual_result' => 'The downloaded file is empty.',
            'expected_result' => 'The file contains the report rows.',
        ];
    }

    private function textFile(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'portal-upload');
        file_put_contents($path, 'This is a plain text attachment used in tests.');

        return new UploadedFile($path, $name, 'text/plain', UPLOAD_ERR_OK, true);
    }
}
