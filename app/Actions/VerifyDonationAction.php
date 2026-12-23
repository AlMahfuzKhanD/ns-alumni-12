<?php

namespace App\Actions;

use App\Models\AccountCategory;
use App\Models\CharityProject;
use App\Models\Donation;
use App\Models\FinancialTransaction;
use App\Support\RecordActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerifyDonationAction
{
    public function execute(Request $request, Donation $donation): Donation
    {
        return DB::transaction(function () use ($request, $donation): Donation {
            $donation = Donation::whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($donation->status !== 'pending') {
                throw ValidationException::withMessages(['donation' => 'Only pending donations can be verified.']);
            }
            $project = CharityProject::whereKey($donation->project_id)->lockForUpdate()->firstOrFail();
            if ($project->project_status !== 'running') {
                throw ValidationException::withMessages(['project' => 'The project cannot receive donations.']);
            }

            $category = AccountCategory::firstOrCreate(['category_name' => 'Project Donation', 'category_type' => 'income'], ['status' => true]);
            $donation->update(['status' => 'verified', 'verified_by' => $request->user()->id, 'verified_at' => now()]);
            FinancialTransaction::create([
                'transaction_type' => 'income', 'category_id' => $category->id,
                'member_id' => $donation->donor_member_id, 'project_id' => $project->id,
                'reference_type' => 'donation', 'reference_id' => $donation->id,
                'amount' => $donation->amount, 'transaction_date' => $donation->donation_date,
                'payment_method' => $donation->payment_method,
                'description' => "Verified donation for {$project->project_code}",
                'created_by' => $request->user()->id,
            ]);
            $project->increment('collected_amount', $donation->amount);
            RecordActivity::add($request, 'donations', 'verified', null, ['donation_id' => $donation->id, 'project_id' => $project->id, 'amount' => $donation->amount]);

            return $donation->fresh()->load('project');
        });
    }
}
