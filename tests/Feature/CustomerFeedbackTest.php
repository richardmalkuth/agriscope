<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\HelpArticleVersion;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['customer-feedback']]);
    $this->staff = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org, $this->staff);
    $grower = Grower::factory()->for($this->org)->create();
    [$this->site,$this->otherSite] = OperationalSite::factory()->count(2)->for($this->org)->for($grower)->create();
    [$this->customer,$this->other] = Customer::factory()->count(2)->for($this->org)->create();
    foreach ([$this->customer, $this->other] as $customer) {
        $customer->growers()->attach($grower, ['organization_id' => $this->org->id]);
        foreach ([$this->site, $this->otherSite] as $site) {
            DB::table('customer_site_publications')->insert(['customer_id' => $customer->id, 'organization_id' => $this->org->id, 'grower_id' => $grower->id, 'operational_site_id' => $site->id]);
        }
    }
    $this->member = User::factory()->create();
    $this->member->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    // Preserve coverage for site-scoped accounts created before role consolidation.
    foreach (['Customer Viewer', 'Customer Operational Site User', Customer::ADMINISTRATOR] as $legacyRole) {
        Role::findOrCreate($legacyRole, 'web');
    }
    foreach ([[$this->customer, 'Customer Operational Site User'], [$this->other, 'Customer Viewer']] as [$customer,$role]) {
        $this->member->assignRole($role);
        DB::table('customer_users')->insert(['customer_id' => $customer->id, 'organization_id' => $this->org->id, 'user_id' => $this->member->id, 'role' => $role, 'site_ids' => json_encode([$this->site->id])]);
    }
    $this->actingAs($this->member)->put(route('organizations.activate', $this->org));
    $this->portal = [$this->org, $this->customer];
    $this->payload = ['operational_site_id' => $this->site->id, 'description' => 'Two cartons arrived bruised.'];
});

test('a customer submits a delivery issue and reads one audited staff response with production disabled', function () {
    $this->get(route('production.history', $this->org))->assertForbidden();
    $this->get(route('customers.portal.show', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->where('feedbackContext.customerId', $this->customer->id));
    $this->get(route('portal-feedback.create', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('sites', 1)->where('sites.0.id', $this->site->id));
    $this->post(route('portal-feedback.store', $this->portal), ['description' => '', 'operational_site_id' => null])->assertSessionHasErrors(['description', 'operational_site_id']);
    $this->post(route('portal-feedback.store', $this->portal), $this->payload + ['customer_id' => $this->other->id, 'response' => 'injected'])->assertSessionHasNoErrors();
    $record = DB::table('customer_feedback')->sole();
    expect($record->customer_id)->toBe($this->customer->id)->and($record->response)->toBeNull();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get(route('staff-feedback.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 1));
    $staff = [$this->org, $record->id];
    $this->get(route('staff-feedback.show', $staff))->assertInertia(fn (AssertableInertia $p) => $p->where('canRespond', true));
    $reply = route('staff-feedback.respond', $staff);
    $this->post($reply, ['response' => ''])->assertSessionHasErrors('response');
    $this->post($reply, ['response' => 'We will replace the cartons.'])->assertRedirect(route('staff-feedback.show', $staff));
    $this->post($reply, ['response' => 'Overwrite'])->assertSessionHasErrors('response');
    $this->actingAs($this->member)->put(route('organizations.activate', $this->org));
    $this->get(route('portal-feedback.show', [...$this->portal, $record->id]))->assertInertia(fn (AssertableInertia $p) => $p->where('record.response', 'We will replace the cartons.')->missing('record.responded_by')->where('canRespond', false));
    expect(DB::table('audit_events')->where('action', 'customer_feedback.responded')->count())->toBe(1);
});

test('feedback stays inside the customer, published site and current role even for customers sharing a grower', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertSessionHasNoErrors();
    $id = DB::table('customer_feedback')->sole()->id;
    $other = [$this->org, $this->other];
    $this->get(route('portal-feedback.index', $other))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0)->where('canSubmit', false));
    $this->get(route('portal-feedback.show', [...$other, $id]))->assertNotFound();
    $this->post(route('portal-feedback.store', $other), $this->payload)->assertForbidden();
    $this->post(route('portal-feedback.store', $this->portal), array_replace($this->payload, ['operational_site_id' => $this->otherSite->id]))->assertNotFound();
    $this->get(route('staff-feedback.index', $this->org))->assertForbidden();
    $this->post(route('staff-feedback.respond', [$this->org, $id]), ['response' => 'Denied'])->assertForbidden();
    DB::table('customer_site_publications')->where('customer_id', $this->customer->id)->delete();
    $this->get(route('portal-feedback.show', [...$this->portal, $id]))->assertNotFound();
    $this->get(route('portal-feedback.index', $this->portal))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertNotFound();
});

test('direct feedback requests revalidate tenant and workflow on reads and writes', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload);
    $id = DB::table('customer_feedback')->sole()->id;
    $foreign = Organization::factory()->create(['enabled_workflows' => ['customer-feedback']]);
    $this->get(route('portal-feedback.show', [$foreign, $this->customer, $id]))->assertNotFound();
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get(route('portal-feedback.index', $this->portal))->assertForbidden();
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertForbidden();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get(route('staff-feedback.show', [$this->org, $id]))->assertForbidden();
    $this->post(route('staff-feedback.respond', [$this->org, $id]), ['response' => 'Denied'])->assertForbidden();
    app(ConfigureOrganizationRoles::class)->handle($foreign, $this->staff);
    $this->put(route('organizations.activate', $foreign));
    $this->get(route('staff-feedback.index', $foreign))->assertInertia(fn (AssertableInertia $p) => $p->has('records.data', 0));
    $this->get(route('staff-feedback.show', [$foreign, $id]))->assertNotFound();
    $this->post(route('staff-feedback.respond', [$foreign, $id]), ['response' => 'Denied'])->assertNotFound();
});

test('staff review feedback and two staff submissions resolve to one audited issue', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload);
    $id = DB::table('customer_feedback')->sole()->id;
    $params = [$this->org, $id];
    $this->org->forceFill(['enabled_workflows' => ['customer-feedback', 'inspection']])->save();
    $colleague = User::factory()->create();
    $colleague->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $colleague->assignRole('Manager');
    $review = route('issues.feedback.create', $params);
    $submit = route('issues.feedback.store', $params);
    $data = array_replace($this->payload, ['description' => 'Four bruised cartons on arrival.', 'severity' => 'Major', 'category' => 'Personnel Handling']);
    foreach ([$this->staff, $colleague] as $user) {
        $this->actingAs($user)->get($review)->assertInertia(fn (AssertableInertia $p) => $p->where('source.description', $this->payload['description'])->has('sites', 1)->where('sites.0.id', $this->site->id));
    }
    $this->post($submit, array_replace($data, ['operational_site_id' => $this->otherSite->id]))->assertSessionHasErrors('operational_site_id');
    $this->post($submit, $data)->assertSessionHasNoErrors();
    $issue = DB::table('operational_issues')->sole();
    expect($issue->source_feedback_id)->toBe($id)->and($issue->reported_by)->toBe($colleague->id)->and($issue->description)->toBe($data['description']);
    $target = route('issues.show', [$this->org, $issue->id]);
    $this->actingAs($this->staff)->post($submit, array_replace($data, ['severity' => 'Minor']))->assertRedirect($target);
    $this->get($review)->assertRedirect($target);
    $this->get($target)->assertInertia(fn (AssertableInertia $p) => $p->where('sourceFeedbackId', $id)->where('issue.severity', 'Major'));
    $this->get(route('staff-feedback.show', $params))->assertInertia(fn (AssertableInertia $p) => $p->where('linkedIssueId', $issue->id));
    expect(DB::table('operational_issues')->count())->toBe(1)->and(DB::table('audit_events')->where('action', 'operational_issue.recorded')->count())->toBe(1);
    $this->actingAs($this->member)->get(route('portal-feedback.show', [...$this->portal, $id]))->assertInertia(fn (AssertableInertia $p) => $p->where('record.description', $this->payload['description'])->missing('linkedIssueId')->missing('sourceFeedbackId'));
    $this->get($target)->assertForbidden();
    $this->post($submit, $data)->assertForbidden();
});

test('linking requires both enabled workflows and access to the source feedback in the active organization', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload);
    $id = DB::table('customer_feedback')->sole()->id;
    $url = route('issues.feedback.store', [$this->org, $id]);
    $this->actingAs($this->staff)->post($url)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $this->post($url)->assertForbidden();
    $otherOrg = Organization::factory()->create(['enabled_workflows' => ['inspection', 'customer-feedback']]);
    app(ConfigureOrganizationRoles::class)->handle($otherOrg, $this->staff);
    $this->put(route('organizations.activate', $otherOrg));
    $this->post(route('issues.feedback.store', [$otherOrg, $id]))->assertNotFound();
    $this->get(route('issues.feedback.create', [$otherOrg, $id]))->assertNotFound();
    expect(DB::table('operational_issues')->count())->toBe(0);
});

test('staff feedback help follows publication, report state and workflow permissions', function () {
    $this->post(route('portal-feedback.store', $this->portal), $this->payload)->assertSessionHasNoErrors();
    $params = [$this->org, DB::table('customer_feedback')->sole()->id];
    $page = route('staff-feedback.show', $params);
    $this->actingAs($this->staff)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $guide->forceFill(['published_at' => now()])->save();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.heading', 'Respond to the customer'));
    $this->org->forceFill(['enabled_workflows' => ['inspection', 'customer-feedback']])->save();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 2)->where('helpSections.1.heading', 'Create a linked operational issue'));
    $responder = User::factory()->create();
    $responder->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $responder->givePermissionTo('customer-feedback.view', 'customer-feedback.respond', 'inspection.view');
    $this->actingAs($responder)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.anchor', 'section-2'));
    $this->get(route('help.staff', [$this->org, 'section' => 'section-3']))->assertNotFound();
    $this->actingAs($this->staff);
    $this->post(route('staff-feedback.respond', $params), ['response' => 'We are checking the delivery.'])->assertSessionHasNoErrors();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.anchor', 'section-3'));
    $this->post(route('issues.feedback.store', $params), $this->payload + ['severity' => 'Major', 'category' => 'Personnel Handling'])->assertSessionHasNoErrors();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.heading', 'Find the operational issue')->where('helpSections.0.anchor', 'section-4'));
    $saved = route('help.staff', [$this->org, 'section' => 'section-4']);
    $this->actingAs($responder)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.anchor', 'section-4'));
    $this->get($saved)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 1)->where('sections.0.heading', 'Find the operational issue'));
    $this->org->forceFill(['enabled_workflows' => ['customer-feedback']])->save();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $this->get($saved)->assertNotFound();
    $this->get(route('help.staff', [$this->org, 'section' => 'section-3']))->assertNotFound();
});
