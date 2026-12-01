<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_article_versions', function (Blueprint $table) {
            $table->id();
            $table->string('scope');
            $table->string('slug');
            $table->unsignedInteger('version');
            $table->string('audience');
            $table->string('title');
            $table->json('sections');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->unique(['scope', 'slug', 'version']);
        });

        $this->draft('staff', 'feedback-follow-up', 'Follow up on customer feedback', [
            ['access' => 'inbox', 'heading' => 'Read the customer’s report', 'body' => 'Open Customer feedback inbox from the dashboard. Select View to read the delivery report and identify its Operational Site.'],
            ['access' => 'respond', 'heading' => 'Respond to the customer', 'body' => 'On the feedback page, enter the response you want the customer to read and select Publish response. The customer can read it in the original feedback thread.'],
            ['access' => 'link', 'heading' => 'Create a linked operational issue', 'body' => 'On the feedback page, select Create operational issue. Check the site and description, choose a category and severity, then select Record issue. If a colleague already created the issue, select View linked issue to continue with the same record.'],
            ['access' => 'issues', 'heading' => 'Find the operational issue', 'body' => 'Open Operational issues from the dashboard and select View beside the issue. Its history records corrective actions, submissions, and reviewer decisions.'],
            ['access' => 'manage', 'heading' => 'Assign the corrective work', 'body' => 'Open the issue and select Assign corrective task. Describe the required action, select an eligible staff member, enter a due date, and assign the task.'],
            ['access' => 'work', 'heading' => 'Submit completion evidence', 'body' => 'In the Corrective task register, select My tasks and then View issue. Start your assigned task. When the work is complete, describe what you did and submit it for verification. You can attach one JPEG or PNG up to 2 MB with your note.'],
            ['access' => 'manage', 'heading' => 'Verify the fix', 'body' => 'In the Corrective task register, select Pending verification and open the issue. Review the completion note and any photo in Issue history. Close the task when the fix is satisfactory, or reopen it with a reason. A different reviewer must verify work you completed yourself.'],
            ['access' => 'manage', 'heading' => 'Share a task and its photo', 'body' => 'On the task, select Manage customer publication and publish it to a customer with access to the site. In Issue history, find the specific submission, select Publish photo, and publish it to that customer. Repeat for each photo you want to share. Withdrawing a photo removes access to it while the task stays visible.'],
        ]);
        $this->draft('customer', 'delivery-feedback-and-tasks', 'Report a delivery issue and track follow-up', [
            ['access' => 'submit', 'heading' => 'Report a delivery issue', 'body' => 'Open Delivery feedback in your customer portal and select Submit delivery feedback. Select the published Operational Site for the delivery, describe what happened, and submit the report. For example, include how many cartons were damaged and what you observed when they arrived.'],
            ['access' => 'feedback', 'heading' => 'Read the staff response', 'body' => 'Open Delivery feedback and select View beside the report. The response appears in that thread when staff publish it.'],
            ['access' => 'tasks', 'heading' => 'Find a published corrective task', 'body' => 'Open Corrective tasks in your customer portal. Select View to see the required action, due date, and current status. This list contains tasks shared with your customer account for sites within your access.'],
            ['access' => 'tasks', 'heading' => 'Open a completion photo', 'body' => 'On the task detail page, look under Completion photos. Select Open photo for the image you want. If you use two-factor authentication, enter a fresh authenticator code. Staff share each photo individually, so a published task can have no photos.'],
        ]);
    }

    /** @param list<array{access:string,heading:string,body:string}> $sections */
    private function draft(string $audience, string $slug, string $title, array $sections): void
    {
        DB::table('help_article_versions')->insert(['scope' => 'global', 'slug' => $slug, 'version' => 1, 'audience' => $audience, 'title' => $title, 'sections' => json_encode($sections, JSON_THROW_ON_ERROR)]);
    }

    public function down(): void
    {
        Schema::drop('help_article_versions');
    }
};
