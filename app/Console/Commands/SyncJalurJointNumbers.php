<?php

namespace App\Console\Commands;

use App\Models\JalurJointData;
use App\Models\JalurJointNumber;
use Illuminate\Console\Command;

class SyncJalurJointNumbers extends Command
{
    protected $signature = 'jalur:sync-joint-numbers
                            {--dry-run : Preview changes without saving}
                            {--force : Skip confirmation}';

    protected $description = 'Sync jalur_joint_numbers table from existing jalur_joint_data';

    public function handle()
    {
        $this->info('🔄 Syncing Joint Numbers from Joint Data...');
        $this->newLine();

        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        if ($dryRun) {
            $this->warn('🔍 DRY RUN - No changes will be saved');
            $this->newLine();
        }

        // Get all unique joint numbers from jalur_joint_data
        $jointData = JalurJointData::select('nomor_joint', 'cluster_id', 'fitting_type_id', 'joint_code')
            ->distinct()
            ->orderBy('nomor_joint')
            ->get();

        $this->info("Found {$jointData->count()} unique joint numbers in jalur_joint_data");
        $this->newLine();

        if (! $force && ! $dryRun) {
            if (! $this->confirm('Do you want to continue?')) {
                $this->warn('Cancelled.');

                return 0;
            }
        }

        $created = 0;
        $existing = 0;
        $updated = 0;
        $errors = 0;

        $this->withProgressBar($jointData, function ($joint) use (&$created, &$existing, &$updated, &$errors, $dryRun) {
            try {
                // Get the actual joint data to get the joint_data ID and timestamp
                $actualJointData = JalurJointData::where('nomor_joint', $joint->nomor_joint)->first();

                // Check if joint number already exists
                $existingJoint = JalurJointNumber::where('nomor_joint', $joint->nomor_joint)->first();

                if ($existingJoint) {
                    // Update is_used status if not already marked as used or if used_by_joint_id is NULL
                    if ((! $existingJoint->is_used || ! $existingJoint->used_by_joint_id) && ! $dryRun && $actualJointData) {
                        $existingJoint->update([
                            'is_used' => true,
                            'is_active' => true,
                            'used_by_joint_id' => $actualJointData->id,
                            'used_at' => $actualJointData->created_at ?? now(),
                            'updated_by' => 1,
                        ]);
                        $updated++;
                    } else {
                        $existing++;
                    }

                    return;
                }

                if (! $dryRun && $actualJointData) {
                    // Create new joint number record
                    JalurJointNumber::create([
                        'nomor_joint' => $joint->nomor_joint,
                        'cluster_id' => $joint->cluster_id,
                        'fitting_type_id' => $joint->fitting_type_id,
                        'joint_code' => $joint->joint_code,
                        'is_used' => true, // Mark as used since it's from actual joint data
                        'is_active' => true,
                        'used_by_joint_id' => $actualJointData->id,
                        'used_at' => $actualJointData->created_at ?? now(),
                        'created_by' => 1, // System user
                        'updated_by' => 1,
                    ]);
                }

                $created++;

            } catch (\Exception $e) {
                $errors++;
                $this->error("Error processing {$joint->nomor_joint}: ".$e->getMessage());
            }
        });

        $this->newLine(2);

        // Summary
        $this->line('=============================================================');
        $this->info('Summary');
        $this->line('=============================================================');

        $this->table(
            ['Metric', 'Count'],
            [
                ['Joint Numbers Processed', $jointData->count()],
                ['New Records Created', $created],
                ['Existing Records Updated', $updated],
                ['Already Up to Date', $existing],
                ['Errors', $errors],
            ]
        );

        if ($created > 0) {
            $this->info("✅ {$created} new joint number records created");
        }

        if ($updated > 0) {
            $this->info("✅ {$updated} joint numbers marked as used");
        }

        if ($existing > 0) {
            $this->line("ℹ️  {$existing} joint numbers already up to date");
        }

        if ($errors > 0) {
            $this->error("❌ {$errors} errors occurred");
        }

        if ($dryRun) {
            $this->newLine();
            $this->warn('💡 This was a dry run. No changes were saved.');
            $this->line('   Remove --dry-run to actually create the records.');
        }

        return 0;
    }
}
