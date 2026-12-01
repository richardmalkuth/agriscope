<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['customer-feedback', 'inspection']]);
    $this->staff = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org);
    $this->staff->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $this->staff->assignRole('Operations Manager');
    $this->admin = User::factory()->withTwoFactor()->create();
    DB::table('system_administrators')->insert(['user_id' => $this->admin->id]);
    $this->customer = Customer::factory()->for($this->org)->create();
    $this->viewer = User::factory()->create();
    $this->viewer->organizations()->attach($this->org, ['portal_only' => true]);
    $this->viewer->assignRole('Customer Viewer');
    DB::table('customer_users')->insert(['organization_id' => $this->org->id, 'customer_id' => $this->customer->id, 'user_id' => $this->viewer->id, 'role' => 'Customer Viewer', 'site_ids' => '[]']);
    $this->staffUrl = route('help.staff', $this->org);
    $this->portalUrl = route('help.customer', [$this->org, $this->customer]);
});

test('draft guides are private until a system administrator approves their exact versions', function () {
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $publish = route('platform.help.publish', $guide->id);
    $this->get($this->staffUrl)->assertRedirect(route('login'));
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get($this->staffUrl)->assertNotFound();
    $this->get(route('staff-feedback.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('hasStaffGuide', false));
    $this->get(route('platform.help.index'))->assertForbidden();
    $this->post($publish)->assertForbidden();
    $this->actingAs($this->admin)->get(route('platform.help.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 2));
    $this->post($publish)->assertRedirect(route('platform.help.index'));
    $this->assertDatabaseHas('help_article_versions', ['id' => $guide->id, 'published_by' => $this->admin->id]);
    $draft = $guide->replicate();
    $draft->version = 2;
    $draft->title = 'Unreleased title';
    $draft->save();
    $this->actingAs($this->staff)->get($this->staffUrl)->assertInertia(fn (AssertableInertia $p) => $p->where('guide.version', 1)->has('sections', 8)->missing('guide.sections'));
    $this->get(route('issues.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('hasStaffGuide', true));
    $this->org->forceFill(['enabled_workflows' => ['customer-feedback']])->save();
    $this->get($this->staffUrl)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 2));
    $this->get($this->portalUrl)->assertNotFound();
    $this->actingAs($this->viewer)->get($this->staffUrl)->assertForbidden();
    $this->get($this->portalUrl)->assertNotFound();
});

test('customer guide rechecks membership, audience, workflow and write permissions for each request', function () {
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::CUSTOMER_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $guide))->assertRedirect();
    $this->actingAs($this->viewer)->put(route('organizations.activate', $this->org));
    $this->get($this->portalUrl)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 3)->where('sections.0.heading', 'Read the staff response'));
    $this->get(route('customers.portal.show', [$this->org, $this->customer]))->assertInertia(fn (AssertableInertia $p) => $p->where('helpContext.customerId', $this->customer->id));
    $other = Customer::factory()->for($this->org)->create();
    $this->get(route('help.customer', [$this->org, $other]))->assertNotFound();
    $foreign = Organization::factory()->create();
    $this->get(route('help.customer', [$foreign, $this->customer]))->assertNotFound();
    setPermissionsTeamId($this->org->id);
    $this->viewer->assignRole(Customer::ADMINISTRATOR);
    DB::table('customer_users')->where('user_id', $this->viewer->id)->update(['role' => Customer::ADMINISTRATOR]);
    $this->get($this->portalUrl)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 4)->where('sections.0.heading', 'Report a delivery issue'));
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $this->get($this->portalUrl)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 2)->where('sections.0.heading', 'Find a published corrective task'));
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get($this->portalUrl)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    DB::table('customer_users')->where('user_id', $this->viewer->id)->delete();
    $this->get($this->portalUrl)->assertNotFound();
});
