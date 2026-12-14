<?php

namespace Modules\CustomerFeedback\Models;

use App\Actions\CustomerPortalAccess;
use App\Models\Customer;
use App\Models\OperationalSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DeliveryFeedback extends Model
{
    protected $table = 'customer_feedback';

    /** @return Builder<self> */
    public static function forOrganization(Organization $organization): Builder
    {
        return self::query()->where('organization_id', $organization->id)->with(['site:id,name,code', 'customer:id,name']);
    }

    /** @return Builder<self> */
    public static function forPortal(CustomerPortalAccess $access): Builder
    {
        return self::forOrganization($access->customer->organization)->where('customer_id', $access->customer->id)
            ->whereIn('operational_site_id', $access->sites()->select('id'));
    }

    /** @return BelongsTo<OperationalSite,$this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(OperationalSite::class, 'operational_site_id')->withTrashed();
    }

    /** @return BelongsTo<Customer,$this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User,$this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /** @return BelongsTo<User,$this> */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by')->withTrashed();
    }

    public function audit(string $action, int $actorId): void
    {
        DB::table('audit_events')->insert(['organization_id' => $this->organization_id, 'user_id' => $actorId, 'action' => $action, 'occurred_at' => now(),
            'details' => json_encode(['feedback_id' => $this->id, 'customer_id' => $this->customer_id, 'operational_site_id' => $this->operational_site_id], JSON_THROW_ON_ERROR)]);
    }

    public const LIST_FIELDS = ['id', 'customer_id', 'operational_site_id', 'created_at', 'responded_at'];

    public const DETAIL_FIELDS = [...self::LIST_FIELDS, 'description', 'response'];
}
