<?php

namespace App\Actions;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class HelpGuideAccess
{
    /** @return array<string,bool> */
    public static function staff(Organization $org, User $actor): array
    {
        $inbox = Gate::allows('viewFeedbackInbox', $org);
        $issues = Gate::allows('viewOperationalIssues', $org);
        $work = $issues && ($actor->hasSystemAccess() || $actor->can('inspection.work'));
        $manage = $issues && ($actor->hasSystemAccess() || $actor->can('inspection.manage-tasks'));

        return [
            'inbox' => $inbox, 'respond' => $inbox && Gate::allows('respondToFeedback', $org), 'link' => $inbox && $work, 'work' => $work, 'manage' => $manage,
            'issues' => $issues,
        ];
    }

    /** @return array<string,bool> */
    public static function customer(Organization $org, CustomerPortalAccess $access): array
    {
        $feedback = in_array('customer-feedback', $org->enabled_workflows, true);
        $tasks = in_array('inspection', $org->enabled_workflows, true);

        return ['submit' => $feedback && $access->canSubmitFeedback(), 'feedback' => $feedback, 'tasks' => $tasks];
    }
}
