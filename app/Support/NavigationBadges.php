<?php

namespace App\Support;

use App\Enums\VisitPurpose;
use App\Enums\VisitStatus;
use App\Models\PatientVisit;
use App\Services\Mcu\McuQueue;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Titik merah di menu CMS: ada data baru sejak petugas terakhir membuka menu tersebut.
 * Waktu terakhir dibuka disimpan di sesi per menu.
 */
class NavigationBadges
{
    private const SESSION_KEY = 'cms_nav_seen';

    /**
     * Beranda tiap role ikut bertitik merah bila salah satu menu di bawahnya punya data baru.
     *
     * @var array<string, array<int, string>>
     */
    private const HOME_MENUS = [
        '/cms/front-office' => ['/cms/front-office/pendaftaran', '/cms/front-office/antrian'],
        '/cms/poli-mcu' => ['/cms/poli-mcu/pemeriksaan', '/cms/poli-mcu/resume'],
    ];

    public function __construct(private readonly McuQueue $queue) {}

    /**
     * Menu yang punya titik merah.
     *
     * @return array<string, bool> href menu => ada data baru
     */
    public function badges(): array
    {
        $seen = session(self::SESSION_KEY, []);

        return collect($this->latestActivity())
            ->map(function (Closure $latest, string $href) use ($seen) {
                $latestAt = $latest();

                if ($latestAt === null) {
                    return false;
                }

                return ! isset($seen[$href]) || Carbon::parse($latestAt)->greaterThan(Carbon::parse($seen[$href]));
            })
            ->all();
    }

    /**
     * Catat bahwa menu dengan path ini baru saja dibuka. Halaman detail (mis. /cms/poli-mcu/pemeriksaan/12)
     * dihitung sebagai menu induknya; beranda hanya dihitung bila halamannya sendiri yang dibuka.
     */
    public function markSeen(string $path): void
    {
        $path = '/'.trim($path, '/');

        $href = collect(array_keys($this->latestActivity()))
            ->filter(fn (string $href) => $path === $href || (! isset(self::HOME_MENUS[$href]) && str_starts_with($path, $href.'/')))
            ->sortByDesc(fn (string $href) => strlen($href))
            ->first();

        if ($href !== null) {
            session()->put(self::SESSION_KEY.'.'.str_replace('.', '_', $href), now()->toIso8601String());
        }
    }

    /**
     * Waktu data terbaru per menu (null bila tidak ada data yang perlu ditindaklanjuti).
     *
     * @return array<string, Closure(): (Carbon|string|null)>
     */
    private function latestActivity(): array
    {
        $menus = [
            '/cms/front-office/pendaftaran' => fn () => PatientVisit::query()
                ->whereDate('visit_date', today())
                ->where('status', VisitStatus::WaitingRegistration)
                ->max('consented_at'),
            '/cms/front-office/antrian' => fn () => PatientVisit::query()->queuedToday()->max('registered_at'),
            '/cms/poli-mcu/pemeriksaan' => fn () => $this->latest($this->queue->awaitingPhysical($this->queue->today())->pluck('registered_at')),
            // Siap resume, atau hasil yang direvisi unit setelah sertifikat terbit (perlu ditinjau ulang).
            '/cms/poli-mcu/resume' => fn () => $this->latest(
                $this->queue->readyForResume($this->queue->today())
                    ->map(fn (PatientVisit $visit) => $visit->stations->max('finished_at'))
                    ->push(PatientVisit::query()->whereNotNull('review_requested_at')->max('review_requested_at')),
            ),
            '/cms/poli-umum' => fn () => PatientVisit::query()
                ->queuedToday()
                ->whereIn('purpose', VisitPurpose::seenByGeneralDoctor())
                ->where('status', VisitStatus::Waiting)
                ->max('registered_at'),
        ];

        // Hasil tiap menu disimpan agar beranda tidak mengulang query menu di bawahnya.
        $menus = array_map(fn (Closure $latest) => $this->memoize($latest), $menus);

        foreach (self::HOME_MENUS as $home => $children) {
            $menus[$home] = fn () => $this->latest(collect($children)->map(fn (string $child) => $menus[$child]()));
        }

        return $menus;
    }

    private function memoize(Closure $callback): Closure
    {
        $isResolved = false;
        $value = null;

        return function () use ($callback, &$isResolved, &$value) {
            if (! $isResolved) {
                $value = $callback();
                $isResolved = true;
            }

            return $value;
        };
    }

    /**
     * @param  Collection<int, mixed>  $times
     */
    private function latest(Collection $times): ?Carbon
    {
        return $times->filter()->map(fn ($time) => Carbon::parse($time))->max();
    }
}
