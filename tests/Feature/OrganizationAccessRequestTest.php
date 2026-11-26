<?php

use App\Models\Organization;
use App\Models\User;
use App\Notifications\OrganizationInvitationIssued;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    $this->seed(OrganizationSeeder::class);
    $this->daybreak = Organization::whereName('Daybreak Fruit Cooperative')->sole();
    $this->cloudbank = Organization::whereName('Cloudbank Growers')->sole();
    $this->applicant = User::factory()->create();
    $this->reviewer = User::factory()->create();
    $this->reviewer->organizations()->attach($this->daybreak);
    setPermissionsTeamId($this->daybreak->id);
    $this->reviewer->assignRole('Organization Administrator');
    setPermissionsTeamId(null);
});

test('only the verified recipient can accept an invitation and receive the assigned role once', function () {
    $guest = User::factory()->create();
    $url = route('access-reviews.invite', $this->daybreak);
    $this->actingAs($this->reviewer)->put(route('organizations.activate', $this->daybreak));
    $input = ['email' => $this->applicant->email, 'role' => 'Viewer'];
    $this->post($url, array_merge($input, ['role' => 'System Administrator']))->assertSessionHasErrors('role');
    $this->post($url, $input)->assertRedirect();
    $this->post($url, $input)->assertSessionHasErrors('email');
    Notification::assertSentOnDemand(OrganizationInvitationIssued::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === $this->applicant->email);
    $id = DB::table('organization_invitations')->sole()->id;
    $accept = route('invitations.accept', $id);
    $this->actingAs($guest)->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('invitations', 0)->missing('organizations')->missing('roles')->where('organization', null));
    $this->post($accept)->assertNotFound();
    $this->actingAs($this->applicant)->put(route('organizations.activate', $this->daybreak))->assertNotFound();
    $this->applicant->forceFill(['email_verified_at' => null])->save();
    $this->post($accept)->assertRedirect(route('verification.notice'));
    $this->applicant->markEmailAsVerified();
    $this->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('invitations.0.id', $id)->where('invitations.0.role', 'Viewer'));
    $this->post($accept, ['role' => 'Operations Manager'])->assertRedirect(route('dashboard'));
    $this->post($accept)->assertNotFound();
    $this->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $this->get(route('organizations.audit', $this->daybreak))->assertForbidden();
    $this->post($url, $input)->assertForbidden();
    $this->assertDatabaseHas('audit_events', ['user_id' => $this->applicant->id, 'organization_id' => $this->daybreak->id, 'action' => 'invitation.accepted']);
});

test('an invitation can be revoked or expire before acceptance', function () {
    $this->actingAs($this->reviewer)->put(route('organizations.activate', $this->daybreak));
    $url = route('access-reviews.invite', $this->daybreak);
    $input = ['email' => $this->applicant->email, 'role' => 'Viewer'];
    $this->post($url, $input)->assertRedirect();
    $id = DB::table('organization_invitations')->sole()->id;
    $this->delete(route('access-reviews.revoke', [$this->cloudbank, $id]))->assertNotFound();
    $this->delete(route('access-reviews.revoke', [$this->daybreak, $id]))->assertRedirect();
    $this->post($url, $input)->assertRedirect();
    $this->actingAs($this->applicant)->post(route('invitations.accept', $id))->assertNotFound();
    $this->travel(8)->days();
    $this->post(route('invitations.accept', DB::table('organization_invitations')->max('id')))->assertNotFound();
    expect($this->applicant->organizations()->exists())->toBeFalse();
});

test('an existing member describes their work and a scoped administrator decides the actual role', function () {
    $url = route('access-requests.store', $this->daybreak);
    $input = ['description' => 'I need to review audit history for this farm.'];
    $this->actingAs($this->applicant)->post($url, $input)->assertNotFound();
    $this->applicant->organizations()->attach($this->daybreak);
    $this->put(route('organizations.activate', $this->daybreak))->assertRedirect();
    $this->post($url, $input + ['requested_role' => 'Organization Administrator'])->assertSessionHasErrors('requested_role');
    $this->post($url, $input)->assertRedirect();
    $this->post($url, $input)->assertSessionHasErrors('description');
    $this->get(route('organizations.audit', $this->daybreak))->assertForbidden();
    $id = DB::table('organization_access_requests')->sole()->id;
    $this->reviewer->organizations()->attach($this->cloudbank);
    setPermissionsTeamId($this->cloudbank->id);
    $this->reviewer->assignRole('Organization Administrator');
    $this->actingAs($this->reviewer)->put(route('organizations.activate', $this->cloudbank));
    $this->get(route('access-reviews.index', $this->cloudbank))->assertInertia(fn (AssertableInertia $p) => $p->has('pending', 0));
    $approve = ['decision' => 'approved', 'granted_role' => 'Operations Manager'];
    foreach ([$this->daybreak, $this->cloudbank] as $org) {
        $this->patch(route('access-reviews.decide', [$org, $id]), $approve)->assertNotFound();
    }
    $this->put(route('organizations.activate', $this->daybreak));
    $decision = route('access-reviews.decide', [$this->daybreak, $id]);
    $this->patch($decision, ['decision' => 'approved', 'granted_role' => 'System Administrator'])->assertSessionHasErrors('granted_role');
    $this->patch($decision, $approve)->assertRedirect();
    $this->patch($decision, $approve)->assertConflict();
    $this->actingAs($this->applicant)->put(route('organizations.activate', $this->daybreak));
    $this->get(route('organizations.audit', $this->daybreak))->assertOk();
    $this->get(route('access-requests.index'))->assertInertia(fn (AssertableInertia $p) => $p->where('history.0.status', 'approved')->missing('roles'));
});

test('a change request cannot restore revoked membership', function () {
    $this->applicant->organizations()->attach($this->daybreak);
    $this->actingAs($this->applicant)->put(route('organizations.activate', $this->daybreak));
    $this->post(route('access-requests.store', $this->daybreak), ['description' => 'Review activity'])->assertRedirect();
    $id = DB::table('organization_access_requests')->sole()->id;
    $this->applicant->organizations()->detach($this->daybreak);
    $this->actingAs($this->reviewer)->put(route('organizations.activate', $this->daybreak));
    $url = route('access-reviews.decide', [$this->daybreak, $id]);
    $this->patch($url, ['decision' => 'approved', 'granted_role' => 'Viewer'])->assertConflict();
    $this->patch($url, ['decision' => 'declined'])->assertRedirect();
    expect($this->applicant->organizations()->exists())->toBeFalse();
});

test('visitors can explore the curated demo without an account or tenant directory', function () {
    $this->get(route('demo'))->assertInertia(fn (AssertableInertia $page) => $page->component('demo')->missing('organizations')->missing('roles'));
    $this->assertGuest();
    $this->get(route('access-requests.index'))->assertRedirect(route('login'));
});

test('the member directory includes only active organization memberships and roles', function () {
    $this->reviewer->organizations()->attach($this->cloudbank);
    $this->applicant->organizations()->attach($this->cloudbank);
    setPermissionsTeamId($this->cloudbank->id);
    $this->reviewer->assignRole('Viewer');
    $this->actingAs($this->reviewer)->put(route('organizations.activate', $this->daybreak));
    $this->get(route('access-reviews.index', $this->daybreak))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.email', $this->reviewer->email)
            ->where('members.data.0.roles', ['Organization Administrator']));
    $this->get(route('access-reviews.index', $this->cloudbank))->assertNotFound();
    $this->put(route('organizations.activate', $this->cloudbank));
    $this->get(route('access-reviews.index', $this->cloudbank))->assertForbidden();
});
