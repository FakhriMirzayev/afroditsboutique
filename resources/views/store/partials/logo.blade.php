{{-- The logo from public/images/brand/brand.svg: symbol = mark | wordmark | logo. --}}
@php([$logoWidth, $logoHeight] = \App\Support\Brand::SYMBOLS[$symbol])
<svg class="{{ $class ?? '' }}" viewBox="0 0 {{ $logoWidth }} {{ $logoHeight }}" fill="currentColor" @if (!empty($label)) role="img" aria-label="{{ $label }}" @else aria-hidden="true" focusable="false" @endif><use href="{{ \App\Support\Brand::sprite() }}#{{ $symbol }}" width="{{ $logoWidth }}" height="{{ $logoHeight }}"/></svg>
