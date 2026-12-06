<?php

use App\Models\Achievement;
use App\Models\Attendance;
use App\Models\CounselingRecord;
use App\Models\Permit;
use App\Models\PointLog;
use App\Models\PointRule;
use App\Models\PointSetting;
use App\Models\Student;
use App\Models\User;
use App\Models\Violation;
use App\Models\WarningLetter;
use App\Notifications\DailyAttendanceReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    PointSetting::current()->update(['initial_point' => 100]);

    $this->student = Student::factory()->create([
        'user_id' => User::factory()->create()->id,
        'current_point' => 65,
        'face_descriptors' => [[0.1, 0.2]],
    ]);

    Attendance::factory()->for($this->student)->create();
    Permit::factory()->for($this->student)->create();
    PointLog::factory()->for($this->student)->create();
    Violation::factory()->for($this->student)->create();
    Achievement::factory()->for($this->student)->create();
    WarningLetter::factory()->for($this->student)->create();
    CounselingRecord::factory()->for($this->student)->create();
    $this->student->user->notify(new DailyAttendanceReminder);

    Storage::disk('public')->put('attendances/2026/11/1-in-abc.jpg', 'x');
    Storage::disk('public')->put('students/face-1.jpg', 'x');
});

test('without --force it only shows what would be reset', function () {
    $this->artisan('trial:reset')
        ->expectsOutputToContain('trial:reset --force')
        ->assertSuccessful();

    expect(Attendance::query()->count())->toBe(1)
        ->and(PointLog::query()->count())->toBe(1)
        ->and($this->student->fresh()->current_point)->toBe(65);
});

test('--force wipes the trial activity and restores every student to the initial point', function () {
    $rulesBefore = PointRule::query()->count();

    $this->artisan('trial:reset', ['--force' => true])->assertSuccessful();

    expect(Attendance::query()->count())->toBe(0)
        ->and(Permit::query()->count())->toBe(0)
        ->and(PointLog::query()->count())->toBe(0)
        ->and(Violation::query()->count())->toBe(0)
        ->and(Achievement::query()->count())->toBe(0)
        ->and(WarningLetter::query()->count())->toBe(0)
        ->and(CounselingRecord::query()->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0);

    $student = $this->student->fresh();

    expect($student->current_point)->toBe(100)
        ->and($student->face_descriptors)->not->toBeEmpty()
        ->and($student->user)->not->toBeNull()
        ->and(PointRule::query()->count())->toBe($rulesBefore);

    Storage::disk('public')->assertMissing('attendances/2026/11/1-in-abc.jpg');
    Storage::disk('public')->assertExists('students/face-1.jpg');
});
