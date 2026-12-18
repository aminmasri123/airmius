<?php

namespace App\Console\Commands;

use App\Models\Club;
use App\Models\User;
use App\Services\DefaultFolderStructureService;
use Illuminate\Console\Command;

class ProvisionDefaultFoldersCommand extends Command
{
    protected $signature = 'airmius:provision-default-folders
        {--clubs : Provision default folders for existing clubs}
        {--trainers : Provision default folders for existing trainers (coach role)}
        {--club= : Provision for a single club ID}
        {--user= : Provision for a single trainer user ID}';

    protected $description = 'Idempotently provision default file manager folders for existing clubs and/or trainers.';

    public function handle(DefaultFolderStructureService $service): int
    {
        $runClubs = (bool) $this->option('clubs') || $this->option('club') !== null;
        $runTrainers = (bool) $this->option('trainers') || $this->option('user') !== null;

        if (! $runClubs && ! $runTrainers) {
            $runClubs = true;
            $runTrainers = true;
        }

        if ($runClubs) {
            $clubCount = 0;
            $folderCount = 0;
            $query = Club::query();
            if ($this->option('club') !== null) {
                $query->whereKey((int) $this->option('club'));
            }
            $query->chunkById(100, function ($clubs) use ($service, &$clubCount, &$folderCount): void {
                foreach ($clubs as $club) {
                    $clubCount++;
                    $folderCount += $service->provisionForClub($club);
                }
            });
            $this->info("Clubs processed: {$clubCount}, folders created: {$folderCount}");
        }

        if ($runTrainers) {
            $trainerCount = 0;
            $folderCount = 0;
            $query = User::query();
            if ($this->option('user') !== null) {
                $query->whereKey((int) $this->option('user'));
            } else {
                $query->role('coach');
            }
            $query->chunkById(100, function ($users) use ($service, &$trainerCount, &$folderCount): void {
                foreach ($users as $user) {
                    $trainerCount++;
                    $folderCount += $service->provisionForTrainer($user);
                }
            });
            $this->info("Trainers processed: {$trainerCount}, folders created: {$folderCount}");
        }

        return self::SUCCESS;
    }
}
