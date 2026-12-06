<?php

namespace App\Console\Commands;

use App\Models\Achievement;
use App\Models\Attendance;
use App\Models\CounselingRecord;
use App\Models\Permit;
use App\Models\PointLog;
use App\Models\PointSetting;
use App\Models\Student;
use App\Models\Violation;
use App\Models\WarningLetter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Wipes everything students did during the trial run so the school can go
 * live from a clean slate: absensi, izin, log poin, pelanggaran, prestasi,
 * surat peringatan, catatan BK and notifications. Every student's point
 * balance goes back to the configured initial point.
 *
 * Accounts, student profiles (incl. registered faces), master data and all
 * settings — point rules, attendance settings, hari libur — are kept.
 *
 * Shows what it would delete unless run with --force.
 */
class ResetTrialActivity extends Command
{
    protected $signature = 'trial:reset
                            {--force : Hapus benar-benar; tanpa opsi ini hanya ditampilkan apa yang akan dihapus}';

    protected $description = 'Reset all attendance and point activity from the trial run and restore every student to the initial point';

    /**
     * Public-disk folders that only hold uploads belonging to the wiped records.
     *
     * @var array<int, string>
     */
    private const UPLOAD_DIRECTORIES = ['attendances', 'permits', 'violations', 'achievements'];

    public function handle(): int
    {
        $initialPoint = PointSetting::current()->initial_point;

        $this->table([__('Data'), __('Jumlah')], [
            [__('Absensi'), Attendance::query()->count()],
            [__('Izin'), Permit::query()->count()],
            [__('Log Poin'), PointLog::query()->count()],
            [__('Pelanggaran'), Violation::query()->count()],
            [__('Prestasi'), Achievement::query()->count()],
            [__('Surat Peringatan'), WarningLetter::query()->count()],
            [__('Catatan BK'), CounselingRecord::query()->count()],
            [__('Notifikasi'), DB::table('notifications')->count()],
            [__('Siswa dengan poin ≠ :point', ['point' => $initialPoint]), Student::query()->where('current_point', '!=', $initialPoint)->count()],
        ]);

        $this->line(__('Foto/lampiran di storage: :dirs', ['dirs' => implode(', ', self::UPLOAD_DIRECTORIES)]));
        $this->line(__('Tetap ada: akun, data siswa & wajah terdaftar, kelas, jurusan, aturan poin, pengaturan, hari libur.'));

        if (! $this->option('force')) {
            $this->newLine();
            $this->warn(__('Belum ada yang dihapus. Jalankan `php artisan trial:reset --force` untuk mereset.'));

            return self::SUCCESS;
        }

        DB::transaction(function () use ($initialPoint): void {
            // Children of a point balance first; point logs point at their
            // source by morph, so no foreign key orders them.
            WarningLetter::query()->delete();
            CounselingRecord::query()->delete();
            PointLog::query()->delete();
            Attendance::query()->delete();
            Permit::query()->delete();
            Violation::query()->delete();
            Achievement::query()->delete();
            DB::table('notifications')->delete();

            Student::query()->update(['current_point' => $initialPoint]);
        });

        // Files go only once the rows are gone for good.
        foreach (self::UPLOAD_DIRECTORIES as $directory) {
            Storage::disk('public')->deleteDirectory($directory);
        }

        $this->info(__('Data uji coba direset. Semua siswa kembali ke :point poin.', ['point' => $initialPoint]));

        return self::SUCCESS;
    }
}
