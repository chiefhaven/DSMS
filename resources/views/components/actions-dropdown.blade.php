@props(['label' => 'Actions'])

<div {{ $attributes->class(['dropdown', 'ms-auto', 'align-self-center']) }}>
    <button
        type="button"
        class="btn btn-primary rounded-pill px-4 dropdown-toggle"
        data-bs-toggle="dropdown"
        aria-haspopup="true"
        aria-expanded="false"
    >
        {{ $label }}
    </button>
    <div class="dropdown-menu dropdown-menu-end">
        {{ $slot }}
    </div>
</div>