
<div style="
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
">
    <img
        src="{{ asset('images/admin-logo.png') }}"
        alt="{{ config('app.name') }} logo"
        style="
            height: 32px;
            width: auto;
            max-width: 45px;
            object-fit: contain;
        "
    >

    <span style="
        font-size: 18px;
        font-weight: 700;
        letter-spacing: -0.5px;
        color: inherit;
        white-space: nowrap;
    ">
        {{ config('app.name') }}
    </span>
</div>
