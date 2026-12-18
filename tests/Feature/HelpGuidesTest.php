<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\Customer;
use App\Models\HelpArticleVersion;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['customer-feedback', 'inspection']]);
    $this->staff = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org);
    $this->staff->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    // Preserve coverage for site-scoped accounts created before role consolidation.
    foreach (['Customer Viewer', 'Customer Operational Site User', Customer::ADMINISTRATOR] as $legacyRole) {
        Role::findOrCreate($legacyRole, 'web');
    }
    $this->staff->assignRole('Organization Administrator');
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

test('encoders and managers cannot access support tools or guide revisions through direct routes', function (string $role) {
    $this->org->forceFill(['enabled_workflows' => ['production', 'inspection']])->save();
    setPermissionsTeamId($this->org->id);
    $this->staff->syncRoles([$role]);
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org))->assertRedirect();
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('administration.canViewAudit', false)->where('administration.canViewHelp', false)
        ->where('administration.canDraftHelp', false)->where('administration.canViewIntegrationMonitor', false)
        ->where('workflowNavigation.productionEntry', true)->where('workflowNavigation.inspectionUpload', true));
    foreach (['organizations.audit', 'integration-monitor.index', 'help.index', 'help.staff', 'help.production-entry', 'help.production-report'] as $route) {
        $this->get(route($route, $this->org))->assertForbidden();
    }
    $this->get(route('help.revisions.index'))->assertForbidden();
    $this->get(route('help.revisions.create', $guide))->assertForbidden();
    $this->post(route('help.revisions.store', $guide), [])->assertForbidden();
    $this->get(route('production.report.show', $this->org))->assertInertia(fn (AssertableInertia $page) => $page->where('hasReportGuide', false));
})->with(['Encoder', 'Manager']);

test('draft guides are private until a system administrator approves their exact versions', function () {
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $publish = route('platform.help.publish', $guide->id);
    $this->get($this->staffUrl)->assertRedirect(route('login'));
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get($this->staffUrl)->assertNotFound();
    $this->get(route('staff-feedback.index', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->where('hasStaffGuide', false));
    $this->get(route('platform.help.index'))->assertForbidden();
    $this->post($publish)->assertForbidden();
    $this->actingAs($this->admin)->get(route('platform.help.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 4));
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

test('an immutable revision stays private until approved and replaces the guide at its stable link', function () {
    $base = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $base))->assertRedirect();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get(route('help.revisions.index'))->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 1)->where('guides.0.pending', false));
    $this->get(route('help.revisions.create', $base))->assertOk();
    $submit = route('help.revisions.store', $base);
    $data = ['title' => 'Updated follow-up guide', 'sections' => array_map(fn ($section) => ['heading' => $section['heading'], 'body' => $section['body']], $base->sections)];
    $tampered = $data;
    $tampered['sections'][0]['access'] = 'tasks';
    $this->post($submit, $tampered)->assertSessionHasErrors('sections.0');
    $this->post($submit, $data)->assertRedirect(route('help.revisions.index'));
    $this->post($submit, $data)->assertRedirect(route('help.revisions.index'));
    $draft = HelpArticleVersion::where('slug', $base->slug)->where('version', 2)->sole();
    expect($draft->drafted_by)->toBe($this->staff->id)->and($draft->sections)->toEqual($base->sections);
    $this->get($this->staffUrl)->assertInertia(fn (AssertableInertia $p) => $p->where('guide.version', 1));
    $this->actingAs($this->viewer)->post($submit, $data)->assertForbidden();
    $this->actingAs($this->staff)->post(route('platform.help.publish', $draft))->assertForbidden();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $draft))->assertRedirect();
    $this->actingAs($this->staff)->get($this->staffUrl)->assertInertia(fn (AssertableInertia $p) => $p->where('guide.title', $data['title'])->where('guide.version', 2));
    $this->post($submit, $data)->assertSessionHasErrors('revision');
    expect($base->fresh()->title)->toBe($base->title);
});

test('declining a proposal keeps the live guide and allows a replacement proposal', function () {
    $base = HelpArticleVersion::where('slug', HelpArticleVersion::CUSTOMER_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $base));
    $data = ['title' => 'Updated customer guide', 'sections' => array_map(fn ($s) => ['heading' => $s['heading'], 'body' => $s['body']], $base->sections)];
    $submit = route('help.revisions.store', $base);
    $this->post($submit, $data)->assertRedirect(route('help.revisions.index'));
    $draft = HelpArticleVersion::where('slug', $base->slug)->where('version', 2)->sole();
    $this->post($submit, array_replace($data, ['title' => 'Another update']))->assertSessionHasErrors('revision');
    $this->post(route('platform.help.decline', $draft))->assertRedirect();
    $this->post(route('platform.help.publish', $draft))->assertRedirect();
    expect($draft->fresh()->published_at)->toBeNull();
    $this->post($submit, array_replace($data, ['title' => 'Another update']))->assertRedirect(route('help.revisions.index'));
    $this->actingAs($this->viewer)->put(route('organizations.activate', $this->org));
    $this->get($this->portalUrl)->assertInertia(fn (AssertableInertia $p) => $p->where('guide.version', 1));
    $this->get(route('help.revisions.create', $base))->assertForbidden();
    $this->actingAs($this->staff)->get(route('help.revisions.index'))->assertOk();
    $foreign = Organization::factory()->create();
    $this->staff->organizations()->attach($foreign);
    $this->put(route('organizations.activate', $foreign))->assertRedirect();
    $this->post($submit, $data)->assertForbidden();
});

test('search links to the same authorized sections as the guide and respects customer scope', function () {
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::CUSTOMER_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $guide))->assertRedirect();
    $this->actingAs($this->viewer)->put(route('organizations.activate', $this->org));
    $search = $this->portalUrl.'?q=damaged+cartons';
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('results', 0)->has('sections', 0));
    $this->get($this->portalUrl.'?q=STAFF+response')->assertInertia(fn (AssertableInertia $p) => $p->where('results.0.anchor', 'section-2')->where('results.0.heading', 'Read the staff response')->missing('results.0.body'));
    $this->get($this->portalUrl)->assertInertia(fn (AssertableInertia $p) => $p->where('sections.0.anchor', 'section-2'));
    $other = Customer::factory()->for($this->org)->create();
    $this->get(route('help.customer', [$this->org, $other, 'q' => 'response']))->assertNotFound();
    $foreign = Organization::factory()->create();
    $this->get(route('help.customer', [$foreign, $this->customer, 'q' => 'response']))->assertNotFound();
    $this->get($this->staffUrl.'?q=response')->assertForbidden();
    setPermissionsTeamId($this->org->id);
    $this->viewer->assignRole(Customer::ADMINISTRATOR);
    DB::table('customer_users')->where('user_id', $this->viewer->id)->update(['role' => Customer::ADMINISTRATOR]);
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('results', 1)->where('results.0.anchor', 'section-1')->where('results.0.excerpt', fn (string $text) => str_contains($text, 'cartons were damaged')));
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('results', 0));
});

test('help search follows the currently published revision for section text and guide titles', function () {
    $base = HelpArticleVersion::where('slug', HelpArticleVersion::STAFF_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $base))->assertRedirect();
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $sections = array_map(fn ($section) => ['heading' => $section['heading'], 'body' => $section['body']], $base->sections);
    $sections[0]['body'] = 'Review refrigerated shipments.';
    $this->post(route('help.revisions.store', $base), ['title' => 'Dispatch handbook', 'sections' => $sections])->assertRedirect();
    $search = $this->staffUrl.'?q=refrigerated';
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('results', 0));
    $this->get($this->staffUrl.'?q=handbook')->assertInertia(fn (AssertableInertia $p) => $p->has('results', 0));
    $revision = HelpArticleVersion::where('slug', $base->slug)->where('version', 2)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $revision))->assertRedirect();
    $this->actingAs($this->staff)->get($search)->assertInertia(fn (AssertableInertia $p) => $p->where('guide.version', 2)->where('results.0.excerpt', 'Review refrigerated shipments.'));
    $this->get($this->staffUrl.'?q=handbook')->assertInertia(fn (AssertableInertia $p) => $p->has('results', 1));
    $this->get($this->staffUrl.'?q%5B%5D=foo')->assertUnprocessable();
});

test('delivery feedback links only to published instructions available to the current customer member', function () {
    $page = route('portal-feedback.index', [$this->org, $this->customer]);
    $this->actingAs($this->viewer)->put(route('organizations.activate', $this->org));
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 0));
    $guide = HelpArticleVersion::where('slug', HelpArticleVersion::CUSTOMER_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $guide))->assertRedirect();
    $this->actingAs($this->viewer)->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 1)->where('helpSections.0.anchor', 'section-2')->where('helpSections.0.heading', 'Read the staff response')->missing('helpSections.0.body'));
    $this->get($this->portalUrl.'?section=section-2')->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 1)->where('sections.0.anchor', 'section-2'));
    $this->get($this->portalUrl.'?section=section-1')->assertNotFound();
    setPermissionsTeamId($this->org->id);
    $this->viewer->assignRole(Customer::ADMINISTRATOR);
    DB::table('customer_users')->where('user_id', $this->viewer->id)->update(['role' => Customer::ADMINISTRATOR]);
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('helpSections', 2)->where('helpSections.0.heading', 'Report a delivery issue'));
    $this->get($this->portalUrl.'?section=section-1')->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 1)->where('sections.0.anchor', 'section-1'));
    $other = Customer::factory()->for($this->org)->create();
    $this->get(route('help.customer', [$this->org, $other, 'section' => 'section-1']))->assertNotFound();
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $this->get($this->portalUrl.'?section=section-1')->assertNotFound();
});

test('the farm report guide is published, searched and opened within the same scope as the report', function () {
    $this->org->forceFill(['enabled_workflows' => ['production']])->save();
    $url = route('help.production-report', $this->org);
    $report = route('production.report.show', $this->org);
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get($report)->assertInertia(fn (AssertableInertia $p) => $p->where('hasReportGuide', false));
    $this->get($url)->assertNotFound();
    $draft = HelpArticleVersion::where('slug', HelpArticleVersion::PRODUCTION_REPORT_GUIDE)->sole();
    $this->actingAs($this->admin)->post(route('platform.help.publish', $draft))->assertRedirect();
    $this->actingAs($this->staff)->get($report)->assertInertia(fn (AssertableInertia $p) => $p->where('hasReportGuide', true));
    $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->where('backUrl', $report)->has('sections', 3));
    $this->get($url.'?q=week+53')->assertInertia(fn (AssertableInertia $p) => $p->where('guideUrl', $url)->where('results.0.heading', 'Include ISO week 53 in period 13'));
    $this->get(route('help.production-report', Organization::factory()->create()))->assertNotFound();
    $this->actingAs($this->viewer)->get($url)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['inspection']])->save();
    $this->actingAs($this->staff)->get($url.'?section=section-3')->assertForbidden();
});

test('the help center searches current publications and rechecks access after switching organization', function () {
    $this->org->forceFill(['enabled_workflows' => ['production', 'inspection', 'customer-feedback']])->save();
    $page = route('help.index', $this->org);
    $this->actingAs($this->staff)->put(route('organizations.activate', $this->org));
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    HelpArticleVersion::query()->update(['published_at' => now()]);
    $production = HelpArticleVersion::where('slug', HelpArticleVersion::PRODUCTION_REPORT_GUIDE)->sole();
    $draft = $production->replicate(['published_at']);
    $draft->version = 2;
    $draft->title = 'Unreleased handbook';
    $draft->save();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 2)
        ->where('guides.1.url', route('help.production-report', $this->org)));
    $this->get($page.'?q=unreleased')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    $this->get($page.'?q=Where+does+week+53+belong%3F')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 1)->where('guides.0.url', route('help.production-report', $this->org))->where('guides.0.results.0.anchor', 'section-3')->where('guides.0.results.0.excerpt', fn ($text) => str_contains($text, 'week 53')));
    $other = Organization::factory()->create(['enabled_workflows' => ['inspection']]);
    app(ConfigureOrganizationRoles::class)->handle($other, $this->staff);
    $this->put(route('organizations.activate', $other))->assertRedirect();
    $this->get($page.'?q=week')->assertNotFound();
    $this->get(route('help.index', [$other, 'q' => 'week 53']))->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
});

test('help center search keeps each customer membership and its section permissions separate', function () {
    HelpArticleVersion::query()->update(['published_at' => now()]);
    $page = route('help.index', $this->org);
    $this->actingAs($this->viewer)->put(route('organizations.activate', $this->org));
    $this->get($page.'?q=completion+evidence')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    $this->get($page.'?q=cartons')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    $second = Customer::factory()->for($this->org)->create();
    DB::table('customer_users')->insert(['organization_id' => $this->org->id, 'customer_id' => $second->id, 'user_id' => $this->viewer->id, 'role' => Customer::ADMINISTRATOR, 'site_ids' => '[]']);
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 1)->where('guides.0.url', $this->portalUrl));
    setPermissionsTeamId($this->org->id);
    $this->viewer->assignRole(Customer::ADMINISTRATOR);
    $this->get($page.'?q=cartons')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 1)->where('guides.0.customer', $second->name)->where('guides.0.url', route('help.customer', [$this->org, $second]))->where('guides.0.results.0.heading', 'Report a delivery issue'));
    DB::table('customer_users')->where('customer_id', $second->id)->delete();
    $this->get($page.'?q=cartons')->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
});
