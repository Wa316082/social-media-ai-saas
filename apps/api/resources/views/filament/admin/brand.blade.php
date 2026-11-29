
{{--<div style="display: flex; align-items: center; gap: 10px; min-width: 0;">--}}
{{--    <img--}}
{{--        src="{{ asset('images/admin-logo.png') }}"--}}
{{--        alt="{{ config('app.name') }} logo"--}}
{{--        style="--}}
{{--            height: 32px;--}}
{{--            width: auto;--}}
{{--            max-width: 45px;--}}
{{--            object-fit: contain;--}}
{{--        "--}}
{{--    >--}}

{{--    <span style="font-size: 18px; font-weight: 700; letter-spacing: -0.5px; color: inherit; white-space: nowrap;">--}}
{{--        {{ config('app.name') }}--}}
{{--    </span>--}}
{{--</div>--}}
@php
    // Optional replacement for your EXISTING resources/views/filament/admin/brand.blade.php.
    // Install/migrate the settings module first. Keep the existing file backed up.
    $branding = app(\App\Domain\Settings\Services\PlatformSettingsService::class)->section('general');
    $logoPath = $branding['logo_path'] ?? null;
    $logoUrl = $logoPath
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($logoPath)
        : asset('images/admin-logo.png');
@endphp
<div style="display:flex;align-items:center;gap:10px;min-width:0;">
    <img
        src="{{ $logoUrl }}"
        alt="{{ $branding['business_name'] }} logo"
        style="height:32px;max-width:45px;width:auto;object-fit:contain;"
    >
    <span style="font-size:18px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
        {{ $branding['business_name'] }}
    </span>
</div>

