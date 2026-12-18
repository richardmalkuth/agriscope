<?php

use App\Actions\ConfigureOrganizationRoles;
use App\Models\HelpArticleVersion;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\ProductSpecification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->org = Organization::factory()->create(['enabled_workflows' => ['production']]);
    $this->actor = User::factory()->create();
    app(ConfigureOrganizationRoles::class)->handle($this->org);
    $this->actor->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $this->actor->assignRole('Encoder');
    $this->actingAs($this->actor)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->farm = OperationalSite::factory()->for($this->org)->create();
    $this->one = ProductSpecification::factory()->for($this->org)->create(['grade' => 'A']);
    $this->two = ProductSpecification::factory()->for($this->org)->create(['grade' => 'B']);
    $this->input = ['farm_id' => $this->farm->id, 'year' => 2026, 'week' => 53];
    $this->previewUrl = route('production.entry.preview', $this->org);
    $this->submitPreview = function (array $boxes) {
        $response = $this->post($this->previewUrl, $this->input + ['boxes' => $boxes])->assertSessionHasNoErrors();
        $token = basename($response->headers->get('Location'));
        $response->assertRedirect(route('production.entry.review', [$this->org, $token]));

        return $token;
    };
});

test('two specifications can be previewed, confirmed and corrected once with blanks preserving values', function () {
    $this->get(route('production.entry.create', $this->org))->assertInertia(fn (AssertableInertia $p) => $p->has('items', 2)->has('farms', 1));
    $token = ($this->submitPreview)([$this->one->id => '100', $this->two->id => '40']);
    $this->assertDatabaseCount('weekly_production_records', 0);
    $this->get(route('production.entry.review', [$this->org, $token]))->assertInertia(fn (AssertableInertia $p) => $p->has('draft.changes', 2)
        ->where('draft.changes.0.before', null)->where('draft.changes.0.after', '100')->where('draft.changes.1.grade', 'B'));
    $url = route('production.entry.confirm', [$this->org, $token]);
    $this->post($url, ['boxes' => [$this->one->id => 900]])->assertRedirect();
    $history = route('production.report.show', ['organizationId' => $this->org->id, 'year' => 2026, 'week' => 53, 'farm_id' => $this->farm->id]);
    $this->get($history)->assertInertia(fn (AssertableInertia $p) => $p->where('totalBoxes', '140')->has('report.rows', 2));
    $correction = ($this->submitPreview)([$this->one->id => '120', $this->two->id => '']);
    $this->get(route('production.entry.review', [$this->org, $correction]))->assertInertia(fn (AssertableInertia $p) => $p->has('draft.changes', 1)->where('draft.changes.0.before', '100')->where('draft.changes.0.after', '120'));
    $correctUrl = route('production.entry.confirm', [$this->org, $correction]);
    $this->post($correctUrl)->assertRedirect($history);
    $this->post($correctUrl)->assertNotFound();
    $this->get($history)->assertInertia(fn (AssertableInertia $p) => $p->where('totalBoxes', '160')->has('report.rows', 2));
    expect(DB::table('audit_events')->where('action', 'production.week_confirmed')->count())->toBe(2);
    $zero = ($this->submitPreview)([$this->one->id => '0']);
    $this->post(route('production.entry.confirm', [$this->org, $zero]))->assertRedirect($history);
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->one->id, 'produced_boxes' => 0]);
});

test('confirmation rejects all changes when quantities or catalog status change after preview', function () {
    $token = ($this->submitPreview)([$this->one->id => 5, $this->two->id => 10]);
    DB::table('weekly_production_records')->insert(['organization_id' => $this->org->id, 'farm_id' => $this->farm->id, 'commodity_id' => DB::table('commodities')->where('code', 'banana')->value('id'),
        'iso_year' => 2026, 'iso_week' => 53, 'product_specification_id' => $this->one->id, 'grade' => 'A', 'produced_boxes' => 20]);
    $this->post(route('production.entry.confirm', [$this->org, $token]))->assertSessionHasErrors('entries');
    $this->assertDatabaseCount('weekly_production_records', 1);
    $this->assertDatabaseHas('weekly_production_records', ['produced_boxes' => 20]);
    $next = ($this->submitPreview)([$this->two->id => 10]);
    $this->two->forceFill(['enabled' => false])->save();
    $this->post(route('production.entry.confirm', [$this->org, $next]))->assertSessionHasErrors('entries');
    $this->get(route('production.entry.review', [$this->org, $next]))->assertInertia(fn (AssertableInertia $p) => $p->where('draft.outdated', true));
    $this->get(route('production.entry.create', [$this->org, 'edit' => $next]))->assertInertia(fn (AssertableInertia $p) => $p->has('items', 1)->where('items.0.id', $this->one->id));
    $this->assertDatabaseCount('weekly_production_records', 1);
});

test('entry validates ISO weeks, item and farm scope, authorization and the preview token', function () {
    $foreign = Organization::factory()->create();
    $item = ProductSpecification::factory()->for($foreign)->create();
    $otherFarm = OperationalSite::factory()->for($foreign)->create();
    $this->post($this->previewUrl, $this->input + ['boxes' => [$item->id => 3]])->assertSessionHasErrors('entries');
    $input = $this->input + ['boxes' => [$this->one->id => 3]];
    $this->post($this->previewUrl, array_replace($input, ['year' => 2025]))->assertSessionHasErrors('week');
    $this->post($this->previewUrl, array_replace($input, ['farm_id' => $otherFarm->id]))->assertSessionHasErrors('farm_id');
    $this->post($this->previewUrl, array_replace($input, ['boxes' => [$this->one->id => -1]]))->assertSessionHasErrors('boxes.'.$this->one->id);
    $this->post(route('production.entry.preview', $foreign), $input)->assertNotFound();
    $token = ($this->submitPreview)([$this->one->id => 3]);
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->post(route('production.entry.confirm', [$this->org, $token]))->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['production']])->save();
    $viewer = User::factory()->create();
    $viewer->organizations()->attach($this->org, ['portal_only' => true]);
    setPermissionsTeamId($this->org->id);
    $viewer->givePermissionTo('production.view', 'production.enter');
    $this->actingAs($viewer)->put(route('organizations.activate', $this->org));
    $this->get(route('production.entry.create', $this->org))->assertForbidden();
    $this->post(route('production.entry.confirm', [$this->org, $token]))->assertForbidden();
    $this->assertDatabaseCount('weekly_production_records', 0);
});

test('blank or identical totals trigger the documented no-change error', function () {
    $message = ['unchanged_quantities' => 'Enter at least one new or changed quantity. Blank quantities preserve the recorded values.'];
    $this->post($this->previewUrl, $this->input + ['boxes' => [$this->one->id => '']])->assertSessionHasErrors($message);
    $token = ($this->submitPreview)([$this->one->id => 100]);
    $this->post(route('production.entry.confirm', [$this->org, $token]))->assertSessionHasNoErrors();
    $this->post($this->previewUrl, $this->input + ['boxes' => [$this->one->id => 100]])->assertSessionHasErrors($message);
});

test('entry help and its validation excerpt require publication and entry access in the active organization', function () {
    setPermissionsTeamId($this->org->id);
    $this->actor->syncRoles(['Organization Administrator']);
    $form = route('production.entry.create', $this->org);
    $section = route('help.production-entry', [$this->org, 'section' => 'section-2']);
    $search = route('help.index', [$this->org, 'q' => 'blank preserves']);
    $this->get($form)->assertInertia(fn (AssertableInertia $p) => $p->where('hasEntryGuide', false));
    $this->get($section)->assertNotFound();
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    HelpArticleVersion::query()->update(['published_at' => now()]);
    $this->get($form)->assertInertia(fn (AssertableInertia $p) => $p->where('hasEntryGuide', true));
    $this->get($section)->assertInertia(fn (AssertableInertia $p) => $p->has('sections', 1)->where('sections.0.heading', 'Why does preview ask for a new or changed quantity?'));
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    $this->get(route('help.production-entry', Organization::factory()->create()))->assertNotFound();
    $this->org->forceFill(['enabled_workflows' => []])->save();
    $this->get($section)->assertForbidden();
    $this->org->forceFill(['enabled_workflows' => ['production']])->save();
    $reader = User::factory()->create();
    $reader->organizations()->attach($this->org);
    setPermissionsTeamId($this->org->id);
    $reader->givePermissionTo('production.view');
    $this->actingAs($reader)->put(route('organizations.activate', $this->org))->assertRedirect();
    $this->get($section)->assertForbidden();
    $this->get($search)->assertInertia(fn (AssertableInertia $p) => $p->has('guides', 0));
    $this->get(route('help.production-report', $this->org))->assertOk();
});

test('a rejected preview preserves the newer total and requires fresh review before saving any corrections', function () {
    setPermissionsTeamId($this->org->id);
    $this->actor->syncRoles(['Organization Administrator']);
    $confirm = fn (string $token) => route('production.entry.confirm', [$this->org, $token]);
    $initial = ($this->submitPreview)([$this->one->id => 100]);
    $this->post($confirm($initial))->assertSessionHasNoErrors();
    $proposed = [$this->one->id => 105, $this->two->id => 20];
    $old = ($this->submitPreview)($proposed);
    $record = DB::table('weekly_production_records')->where('product_specification_id', $this->one->id);
    $record->update(['produced_boxes' => 110]);
    $review = route('production.entry.review', [$this->org, $old]);
    $this->post($confirm($old))->assertRedirect($review)->assertSessionHasErrors('entries');
    $this->get($review)->assertInertia(fn (AssertableInertia $p) => $p->where('draft.outdated', true)->where('hasRecoveryGuide', false));
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->one->id, 'produced_boxes' => 110]);
    $this->assertDatabaseCount('weekly_production_records', 1);
    HelpArticleVersion::where('slug', HelpArticleVersion::PRODUCTION_ENTRY_GUIDE)->update(['published_at' => now()]);
    $this->get($review)->assertInertia(fn (AssertableInertia $p) => $p->where('hasRecoveryGuide', true));
    $this->get(route('help.production-entry', [$this->org, 'section' => 'section-4']))->assertInertia(fn (AssertableInertia $p) => $p->where('sections.0.heading', 'Recover from an outdated preview'));
    $record->update(['produced_boxes' => 100]);
    $this->post($confirm($old))->assertSessionHasErrors('entries');
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->one->id, 'produced_boxes' => 100]);
    $record->update(['produced_boxes' => 110]);
    $this->get(route('production.entry.create', [$this->org, 'edit' => $old]))->assertInertia(fn (AssertableInertia $p) => $p->where('initial.boxes.'.$this->one->id, '105'));
    $fresh = ($this->submitPreview)($proposed);
    $this->get(route('production.entry.review', [$this->org, $fresh]))->assertInertia(fn (AssertableInertia $p) => $p->where('draft.changes.0.before', '110')->where('draft.changes.0.after', '105'));
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->one->id, 'produced_boxes' => 110]);
    $this->post($confirm($old))->assertNotFound();
    $this->post($confirm($fresh))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->one->id, 'produced_boxes' => 105]);
    $this->assertDatabaseHas('weekly_production_records', ['product_specification_id' => $this->two->id, 'produced_boxes' => 20]);
});
