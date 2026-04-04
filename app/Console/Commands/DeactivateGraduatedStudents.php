<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\Role;
use Illuminate\Support\Facades\Log;

class DeactivateGraduatedStudents extends Command
{
    protected $signature = 'students:deactivate-graduated 
                            {--grade=12 : Grade level to deactivate (default: 12)}
                            {--dry-run : Show what would be deactivated without actually doing it}';

    protected $description = 'Deactivate all students in Grade 12 (or specified grade) at end of school year';

    public function handle()
    {
        $gradeLevel = $this->option('grade');
        $dryRun = $this->option('dry-run');

        $this->info("🎓 Starting graduation deactivation process...");
        $this->info("📊 Target: Grade {$gradeLevel} students");

        // Get student role
        $studentRole = Role::where('slug', 'student')->first();

        if (!$studentRole) {
            $this->error('❌ Student role not found!');
            return 1;
        }

        // Find all Grade 12 students who are still active
        $students = User::whereHas('roles', function ($query) use ($studentRole) {
            $query->where('role_id', $studentRole->id);
        })
        ->where('grade_level', $gradeLevel)
        ->where('is_active', true)
        ->get();

        if ($students->isEmpty()) {
            $this->info("✅ No active Grade {$gradeLevel} students found. Nothing to do.");
            return 0;
        }

        $this->info("📋 Found {$students->count()} active Grade {$gradeLevel} student(s)");

        if ($dryRun) {
            $this->warn("🔍 DRY RUN MODE - No changes will be made");
            $this->table(
                ['ID', 'Name', 'Email', 'Grade'],
                $students->map(fn($s) => [$s->id, $s->name, $s->email, $s->grade_level])
            );
            $this->info("💡 Run without --dry-run to actually deactivate these students");
            return 0;
        }

        if (!$this->confirm("⚠️  Are you sure you want to deactivate {$students->count()} student(s)?")) {
            $this->info('❌ Cancelled by user');
            return 0;
        }

        $deactivatedCount = 0;

        foreach ($students as $student) {
            try {
                $student->update(['is_active' => false]);
                $deactivatedCount++;
                $this->line("✓ Deactivated: {$student->name} (ID: {$student->id})");
            } catch (\Exception $e) {
                $this->error("✗ Failed to deactivate {$student->name}: " . $e->getMessage());
                Log::error("Failed to deactivate student {$student->id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("✅ Successfully deactivated {$deactivatedCount} out of {$students->count()} students");

        Log::info("Graduated students deactivated", [
            'grade_level' => $gradeLevel,
            'total' => $students->count(),
            'deactivated' => $deactivatedCount,
        ]);

        return 0;
    }
}