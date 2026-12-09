<?php

namespace App\Http\Controllers;

use App\Actions\RevokeCustomerMember;
use App\Models\Customer;
use App\Models\Grower;
use App\Models\OperationalSite;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DirectoryArchiveController
{
    public function __invoke(Request $request, int $organizationId, string $directory, int $recordId): RedirectResponse
    {
        $organization = $request->attributes->get('activeOrganization');
        abort_unless($organization instanceof Organization && $organization->id === $organizationId, 404);
        Gate::authorize($directory === 'customers' ? 'manageCustomers' : 'manageOperationalSites', $organization);
        $request->validate(['archived' => ['required', 'boolean']]);
        $archive = $request->boolean('archived');
        DB::transaction(function () use ($organization, $directory, $recordId, $archive, $request): void {
            Organization::whereKey($organization->id)->lockForUpdate()->firstOrFail();
            [$model, $label] = match ($directory) {
                'customers' => [Customer::class, 'customer'],
                'growers' => [Grower::class, 'grower'],
                'operational-sites' => [OperationalSite::class, 'operational_site'],
                default => abort(404),
            };
            $record = $model::withTrashed()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($recordId);
            if ($record->trashed() === $archive) {
                return;
            }
            if ($archive && $record instanceof Grower && $record->sites()->exists()) {
                throw ValidationException::withMessages(['archived' => 'Open this grower and archive each active operational site first.']);
            }
            if (! $archive && $record instanceof OperationalSite && $record->grower_id !== null && ! $record->grower()->exists()) {
                throw ValidationException::withMessages(['archived' => 'Restore this site’s grower first.']);
            }
            if ($archive && $record instanceof Customer) {
                $this->revokeCustomerAccess($record);
            }
            if ($archive && $record instanceof OperationalSite) {
                DB::table('customer_site_publications')->where('organization_id', $organization->id)->where('operational_site_id', $recordId)->delete();
            }
            if ($archive) {
                $record->delete();
            } else {
                $record->restore();
            }
            DB::table('audit_events')->insert([
                'organization_id' => $organization->id, 'user_id' => $request->user()->id,
                'action' => $label.($archive ? '.archived' : '.restored'), 'occurred_at' => now(),
                'details' => json_encode([$label.'_id' => $recordId], JSON_THROW_ON_ERROR),
            ]);
        }, 3);

        return back();
    }

    private function revokeCustomerAccess(Customer $customer): void
    {
        $scope = ['organization_id' => $customer->organization_id, 'customer_id' => $customer->id];
        DB::table('organization_invitations')->where($scope)->whereNull('revoked_at')->whereNull('accepted_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('customer_users')->where($scope)->orderBy('user_id')->pluck('user_id') as $userId) {
            app(RevokeCustomerMember::class)->handle($customer, $userId);
        }
        DB::table('customer_site_publications')->where($scope)->delete();
    }
}
