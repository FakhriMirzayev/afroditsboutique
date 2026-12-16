{{-- Line icons, 24×24, drawn in the current text colour. --}}
<svg class="icon {{ $class ?? '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($name)
  @case('bag')
    <path d="M5.5 8.5h13l-1 11.5h-11l-1-11.5Z"/><path d="M9 8.5V7a3 3 0 0 1 6 0v1.5"/>
    @break
  @case('menu')
    <path d="M4 9h16M4 15h16"/>
    @break
  @case('close')
    <path d="M6 6l12 12M18 6 6 18"/>
    @break
  @case('search')
    <circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>
    @break
  @case('arrow')
    <path d="M4.5 12h15M14 6.5l5.5 5.5-5.5 5.5"/>
    @break
  @case('plus')
    <path d="M12 5.5v13M5.5 12h13"/>
    @break
  @case('minus')
    <path d="M5.5 12h13"/>
    @break
  @case('check')
    <path d="m5.5 12.5 4.2 4.2L18.5 8"/>
    @break
  @case('phone')
    <path d="M7.2 4.2 9.6 4.8l1.1 3.4-1.8 1.3a10.4 10.4 0 0 0 5.6 5.6l1.3-1.8 3.4 1.1.6 2.4c.2.8-.4 1.6-1.2 1.7C11.6 19.1 4.9 12.4 5.5 5.4c.1-.8.9-1.4 1.7-1.2Z"/>
    @break
  @case('chat')
    <path d="M4.5 12a7.5 7.5 0 1 1 3.1 6.1L4.5 19l.9-3A7.4 7.4 0 0 1 4.5 12Z"/>
    @break
  @case('at')
    <circle cx="12" cy="12" r="3.6"/><path d="M15.6 8.4v4.6a2.4 2.4 0 0 0 4.8 0V12a8.4 8.4 0 1 0-3.3 6.7"/>
    @break
  @case('pin')
    <path d="M12 20.5s-6.2-5.3-6.2-10.4a6.2 6.2 0 0 1 12.4 0c0 5.1-6.2 10.4-6.2 10.4Z"/><circle cx="12" cy="10" r="2.2"/>
    @break
  @case('clock')
    <circle cx="12" cy="12" r="8.2"/><path d="M12 7.6V12l2.8 1.9"/>
    @break
  @case('home')
    <path d="M4.5 10.5 12 4.5l7.5 6v8a1 1 0 0 1-1 1h-13a1 1 0 0 1-1-1v-8Z"/><path d="M9.8 19.5v-5.2h4.4v5.2"/>
    @break
  @case('grid')
    <rect x="4.2" y="4.2" width="6.2" height="6.2" rx="1.4"/><rect x="13.6" y="4.2" width="6.2" height="6.2" rx="1.4"/>
    <rect x="4.2" y="13.6" width="6.2" height="6.2" rx="1.4"/><rect x="13.6" y="13.6" width="6.2" height="6.2" rx="1.4"/>
    @break
  @case('truck')
    <path d="M3.5 7.5h10v9h-10z"/><path d="M13.5 11h3.2l2.8 3v2.5h-6z"/><circle cx="7" cy="18" r="1.6"/><circle cx="16.6" cy="18" r="1.6"/>
    @break
  @case('flower')
    <circle cx="12" cy="9" r="2.1"/><path d="M12 6.9c0-2 1-3.4 2.6-3.4 1 0 1.7.7 1.7 1.7 0 1.9-1.9 2.9-4.3 2.9"/>
    <path d="M12 6.9c0-2-1-3.4-2.6-3.4-1 0-1.7.7-1.7 1.7 0 1.9 1.9 2.9 4.3 2.9"/>
    <path d="M12 11.1c-1.8.8-3.4.3-4-1.1-.4-.9 0-1.8.9-2.2 1.7-.8 3.3.8 4 2.9"/>
    <path d="M12 11.1c1.8.8 3.4.3 4-1.1.4-.9 0-1.8-.9-2.2-1.7-.8-3.3.8-4 2.9"/>
    <path d="M12 11.4V20"/><path d="M12 15.5c1.9 0 3.2-1 3.6-2.6"/>
    @break
  @case('gift')
    <rect x="4.2" y="9.2" width="15.6" height="10.6" rx="1.4"/><path d="M3.4 9.2h17.2M12 9.2V19.8"/>
    <path d="M12 9.2C10.6 6.6 9.4 5.2 8.1 5.2a2 2 0 0 0 0 4h3.9M12 9.2c1.4-2.6 2.6-4 3.9-4a2 2 0 0 1 0 4H12"/>
    @break
@endswitch
</svg>
