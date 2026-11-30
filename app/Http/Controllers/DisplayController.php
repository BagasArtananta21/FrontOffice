<?php

namespace App\Http\Controllers;

use App\Models\DisplayDevice;
use App\Models\Bidang;
use App\Models\Kunjungan;
use App\Services\DisplayDeviceService;
use App\Exceptions\SignatureStorageException;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Database\QueryException;
use App\Http\Requests\StoreKunjunganRequest;
use App\Models\SlideIdle;
use App\Services\KunjunganService;
use App\Rules\SignatureImage;
use App\Services\SystemSettingService;

class DisplayController extends Controller
{
    private const PAIR_FAILED = 'PIN tidak valid atau tidak dapat digunakan. Bila PIN sudah benar, coba tekan "Putuskan Display" di panel admin, lalu coba lagi.';

    private const OPEN_FAILED = 'Display tidak dapat dibuka. Bila sudah terpasang di browser atau PC lain, tekan "Putuskan display" di panel admin, lalu buka halaman ini lagi.';

    private const TIMEOUT_NOTICE = [
        'title' => 'Waktu tanda tangan habis',
        'text' => 'Kunjungan Anda tetap tercatat tanpa tanda tangan.',
    ];
    
    private const SHOWN_VISIT_SESSION_KEY = 'display_shown_visit';

    private const SUBMIT_FAILED = 'Terjadi kesalahan. Silakan coba lagi atau hubungi petugas.';

    public function pairForm(): View {
        return view('display.pair');
    }

    public function show(Request $request): View {
        /** @var DisplayDevice $device */
        $device = $request->attributes->get('display_device');
        $expiredNow = $this->releaseExpiredSignatureRequest($device);
        $waiting = $device->kunjunganMenunggu;
        $timedOutSinceShown = $this->timedOutSinceShown($waiting);

        return view('display.index', [
            'opd' => $device->opd,
            'bidang' => Bidang::active()->orderBy('nama_bidang')->get(['id', 'nama_bidang']),
            'waitingKey' => $device->waitingKey(),
            'summary' => $waiting ? $this->visitSummary($waiting) : null,
            'notice' => ($expiredNow || $timedOutSinceShown || session('display_notice') === 'timeout') ? self::TIMEOUT_NOTICE : null,            
            'signatureSecondsLeft' => $device->signatureSecondsLeft(),
            'reloadKey' => $device->reloadKey(),
            'clearFormKey' => $device->clearFormKey(),
            'idleMinutes' => app(SystemSettingService::class)->get(SystemSettingService::IDLE_SCREENSAVER_MINUTES),
            'slides' => SlideIdle::query()->orderBy('urutan')->get(),
            'slideSeconds' => app(SystemSettingService::class)->get(SystemSettingService::SLIDE_DURATION_SECONDS),
            'confirmationSeconds' => app(SystemSettingService::class)->get(SystemSettingService::CONFIRMATION_SECONDS),
        ]);
    }

    public function status(Request $request): JsonResponse {
        /** @var DisplayDevice $device */
        $device = $request->attributes->get('display_device');

        if ($this->releaseExpiredSignatureRequest($device)) {
            session()->flash('display_notice', 'timeout');
        }

        if ($device->terakhir_aktif === null || $device->terakhir_aktif->lessThan(now()->subSeconds(10))){
            $device->timestamps = false;
            $device->terakhir_aktif = now();
            $device->saveQuietly();
        }

        return response()->json([
            'status' => 'ok',
            'waiting_key' => $device->waitingKey(),
            'csrf_token' => csrf_token(),
            'reload_key' => $device->reloadKey(),
            'clear_form_key' => $device->clearFormKey(),
        ]);
    }

    public function pair(Request $request, DisplayDeviceService $displays): RedirectResponse {
        $validated = $request->validate(
            ['pin' => ['required', 'string', 'digits:6']],
            ['pin.digits' => 'PIN terdiri dari 6 angka.'],
            ['pin' => 'PIN'],
        );

        $token = $displays->pair($validated['pin']);

        if ($token === null) {
            Log::warning('Pemasangan Display Gagal', ['ip' => $request->ip()]);
            throw ValidationException::withMessages(['pin' => self::PAIR_FAILED]);
        }

        return redirect()->route('display.show')
            ->withCookie(cookie()->forever(DisplayDevice::COOKIE, $token));
    }

    public function open(Request $request, DisplayDeviceService $displays): RedirectResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessPanel(filament()->getPanel('admin')),
            403,
            'Hanya Admin FO yang dapat membuka display dari halaman ini.',
        );

        $current = DisplayDevice::findActiveByToken($request->cookie(DisplayDevice::COOKIE));

        if ($current?->opd_id === $user->opd_id) {
            return redirect()->route('display.show');
        }

        $device = DisplayDevice::query()
            ->where('opd_id', $user->opd_id)
            ->where('aktif', true)
            ->first();

        $token = $device ? $displays->claim($device) : null;

        abort_if($token === null, 403, self::OPEN_FAILED);

        return redirect()->route('display.show')
            ->withCookie(cookie()->forever(DisplayDevice::COOKIE, $token));
    }

    public function unpair(): RedirectResponse {
        Cookie::expire(DisplayDevice::COOKIE);
        return redirect()->route('display.pair');
    }

    /**
     * The display page sends the form with fetch and expects JSON, so the guest
     * stays on the same page and the Fullscreen API is not ended. A plain form
     * post (no JavaScript) still gets the redirects.
     */
    public function storeVisit(StoreKunjunganRequest $request, KunjunganService $kunjunganService): RedirectResponse|JsonResponse
    {
        /** @var DisplayDevice $device */
        $device = $request->attributes->get('display_device');
        $wantsJson = $request->expectsJson();

        try {
            $kunjungan = $kunjunganService->submitFromDisplay($device, $request->validated());
        } catch (QueryException|SignatureStorageException $e) {
            report($e);

            if ($wantsJson) {
                return response()->json(['message' => self::SUBMIT_FAILED], 500);
            }

            return back()
                ->withInput()
                ->withErrors(['form' => self::SUBMIT_FAILED]);
        }

        if (! $kunjungan) {
            return $wantsJson
                ? response()->json(['status' => 'waiting'], 409)
                : redirect()->route('display.show');
        }

        return $wantsJson
            ? response()->json(['status' => 'ok'])
            : redirect()->route('display.confirmation');
    }


    public function storeSignature(Request $request, KunjunganService $kunjunganService): RedirectResponse
    {
        $validated = $request->validate(
            ['tanda_tangan' => ['required', 'string', 'max:500000', new SignatureImage()]],
            ['tanda_tangan.required' => 'Tanda tangan wajib diisi.'],
        );

        /** @var DisplayDevice $device */
        $device = $request->attributes->get('display_device');

        try {
            $kunjungan = $kunjunganService->recordSignature($device, $validated['tanda_tangan']);
        } catch (QueryException|SignatureStorageException $e) {
            report($e);

            return back()->withErrors(['form' => 'Terjadi kesalahan. Silakan coba lagi atau hubungi petugas.']);
        }

        if (! $kunjungan) {
            return redirect()->route('display.show');
        }

        return redirect()->route('display.confirmation');
    }

    private function visitSummary(Kunjungan $kunjungan): array
    {
        return array_filter([
            'Nama' => $kunjungan->nama_tamu,
            'Instansi' => $kunjungan->instansi_asal,
            'Bidang yang dituju' => $kunjungan->bidang?->nama_bidang,
            'Pegawai yang dituju' => $kunjungan->pegawai_tujuan,
            'Keperluan' => $kunjungan->keperluan,
        ], fn ($value) => filled($value));
    }

    private function releaseExpiredSignatureRequest(DisplayDevice $device): bool
    {
        if (! $device->signatureRequestExpired()) {
            return false;
        }

        $released = app(KunjunganService::class)->expireSignatureRequest($device);
        $device->refresh();

        return $released;
    }

    private function timedOutSinceShown(?Kunjungan $waiting): bool
    {
        if ($waiting !== null) {
            session()->put(self::SHOWN_VISIT_SESSION_KEY, $waiting->getKey());

            return false;
        }

        $shownId = session()->pull(self::SHOWN_VISIT_SESSION_KEY);

        if ($shownId === null) {
            return false;
        }

        $visit = Kunjungan::query()->find($shownId);

        return $visit !== null
            && $visit->tanda_tangan === null
            && $visit->alasan_tanpa_ttd === Kunjungan::REASON_TIMEOUT;
    }

    public function confirmation(): View {
        return view('display.confirmation', [
            'seconds' => app(SystemSettingService::class)->get(SystemSettingService::CONFIRMATION_SECONDS),
        ]);
    }
    
}
