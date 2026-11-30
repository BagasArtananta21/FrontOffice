<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.jpeg') }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    class="min-h-screen"
    x-data="displayScreen('{{ route('display.status') }}', @js($waitingKey), @js($notice), @js($reloadKey), @js($clearFormKey), @js($idleMinutes), @js($confirmationSeconds))"
    x-init="start()"
>
    @if ($summary)
        @include('display.partials.signature-request')
    @else
        <section x-show="screensaver" x-cloak x-on:click="wake()" class="fixed inset-0 z-50 cursor-pointer bg-black">
            @if ($slides->isNotEmpty())
                <div x-data="slideshow({{ $slides->count() }}, {{ $slideSeconds }})" class="relative h-full w-full">
                    @foreach ($slides as $slide)
                        <img src="{{ $slide->url() }}" alt=""
                            x-show="index === {{ $loop->index }}"
                            x-transition.opacity.duration.700ms
                            class="absolute inset-0 h-full w-full object-contain">
                    @endforeach
                </div>
            @else
                <div class="flex h-full w-full flex-col items-center justify-center gap-8 bg-white">
                    <img src="{{ $opd->logo ? asset('storage/'.$opd->logo) : asset('images/icons/logo-placeholder.svg') }}" alt="" class="h-48 w-auto">
                    <p class="text-5xl font-bold text-primary">{{ $opd->nama_opd }}</p>
                </div>
            @endif
        </section>

        {{-- Thank-you screen on the same page, so a fullscreen display stays fullscreen after a submit. --}}
        <section x-show="confirmed" x-cloak class="fixed inset-0 z-40 flex flex-col items-center justify-center overflow-hidden bg-white px-12 text-center">
            @include('display.partials.thank-you', ['seconds' => $confirmationSeconds])
        </section>

        <section class="flex h-screen flex-col overflow-hidden bg-page px-10 py-18">
            <div class="mx-auto w-full max-w-7xl">
                <div class="flex items-start justify-between gap-6">
                    <div>
                        <h1 class="text-3xl font-semibold text-primary">Formulir Buku Tamu - {{ $opd->kode_opd }}</h1>
                        <p class="mt-2 text-xl text-ink">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>
                    </div>

                    <button type="button" x-show="canFullscreen && ! fullscreen" x-cloak @click="enterFullscreen()"
                        class="flex h-14 shrink-0 items-center gap-3 rounded-md border border-inactive bg-white px-6 text-lg font-medium text-ink hover:bg-slate-100">
                        <img src="{{ asset('images/icons/placeholder.svg') }}" alt="" class="size-6">
                        Layar penuh
                    </button>
                </div>

                @error('form')
                    <div role="alert" data-display-error class="mt-4 rounded-md bg-danger/10 px-5 py-4 text-xl font-medium text-danger">{{ $message }}</div>
                @enderror

                <div x-show="formError" x-cloak x-text="formError" role="alert" class="mt-4 rounded-md bg-danger/10 px-5 py-4 text-xl font-medium text-danger"></div>

                <form x-ref="guestForm" @submit.prevent="submitVisit($event)" method="POST" action="{{ route('display.kunjungan.store') }}" class="mt-6 grid grid-cols-2 content-start gap-x-10 gap-y-8">
                    @csrf
                    <div class="space-y-6">
                        <x-display.field name="nama_tamu" label="Nama" required>
                            <input id="nama_tamu" name="nama_tamu" type="text" value="{{ old('nama_tamu') }}" autocomplete="off" required class="display-input">
                        </x-display.field>

                        <x-display.field name="jenis_kelamin" label="Jenis kelamin" required :for="false">
                            <div class="grid grid-cols-2 gap-4">
                                @foreach (\App\Models\Kunjungan::JENIS_KELAMIN as $value => $label)
                                    <label class="flex h-16 cursor-pointer items-center justify-center rounded-md border border-inactive bg-white text-xl font-medium text-ink has-checked:border-primary has-checked:bg-primary has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-tertiary">
                                        <input
                                            type="radio"
                                            name="jenis_kelamin"
                                            value="{{ $value }}"
                                            @checked(old('jenis_kelamin') === $value)
                                            required
                                            class="sr-only"
                                        >
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </x-display.field>

                        <x-display.field name="no_hp" label="Nomor HP">
                            <input id="no_hp" name="no_hp" type="tel" inputmode="numeric" value="{{ old('no_hp') }}" autocomplete="off" class="display-input">
                        </x-display.field>

                        <x-display.field name="instansi_asal" label="Instansi asal">
                            <input id="instansi_asal" name="instansi_asal" type="text" value="{{ old('instansi_asal') }}" autocomplete="off" class="display-input">
                        </x-display.field>

                        <x-display.field name="alamat" label="Alamat">
                            <input id="alamat" name="alamat" type="text" value="{{ old('alamat') }}" maxlength="255" autocomplete="off" class="display-input">
                        </x-display.field>
                    </div>

                    <div class="space-y-5">
                        <x-display.field name="bidang_id" label="Bidang yang dituju">
                            <select id="bidang_id" name="bidang_id" class="display-input">
                                <option value="">Belum tahu</option>
                                @foreach ($bidang as $item)
                                    <option value="{{ $item->id }}" @selected(old('bidang_id') === $item->id)>{{ $item->nama_bidang }}</option>
                                @endforeach
                            </select>
                        </x-display.field>

                        <x-display.field name="pegawai_tujuan" label="Pegawai yang dituju">
                            <input id="pegawai_tujuan" name="pegawai_tujuan" type="text" value="{{ old('pegawai_tujuan') }}" maxlength="255" autocomplete="off" class="display-input">
                        </x-display.field>

                        <x-display.field name="keperluan" label="Keperluan" required>
                            <textarea id="keperluan" name="keperluan" rows="2" maxlength="1000" required class="display-input">{{ old('keperluan') }}</textarea>
                        </x-display.field>

                        <x-display.field name="tanda_tangan" label="Tanda tangan" required :for="false">
                            <div x-data="signaturePad(@js(old('tanda_tangan')))" class="relative">
                                <canvas x-ref="canvas" class="h-48 w-full touch-none rounded-md border border-inactive bg-white"></canvas>

                                <button type="button" @click="clear()"
                                    class="absolute right-3 top-3 rounded-md bg-page px-5 py-3 text-lg font-medium text-ink">
                                    Ulangi
                                </button>

                                <input type="hidden" name="tanda_tangan" :value="value">
                            </div>
                        </x-display.field>

                    </div>

                    <div class="col-span-2">
                        <button type="submit" :disabled="submitting" class="h-16 w-full rounded-md bg-primary text-2xl font-semibold text-white hover:bg-tertiary disabled:opacity-60" x-text="submitting ? 'Mengirim...' : 'Kirim'">
                            Kirim
                        </button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    <p x-show="offline" x-cloak class="fixed bottom-6 right-6 rounded-md bg-danger px-5 py-3 text-xl font-medium text-white">
        Tidak terhubung ke server
    </p>
</body>
</html>
