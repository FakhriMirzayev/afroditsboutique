@if ($paginator->total() > 0)
  <div class="crm-pagination">
    <span>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} / {{ $paginator->total() }}</span>
    @if ($paginator->hasPages())
      <nav class="crm-pages" aria-label="Səhifələr">
        @if ($paginator->onFirstPage())
          <span class="disabled" aria-hidden="true"><i class="ti ti-chevron-left"></i></span>
        @else
          <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Əvvəlki"><i class="ti ti-chevron-left"></i></a>
        @endif
        @foreach ($elements as $element)
          @if (is_string($element))
            <span class="disabled">…</span>
          @endif
          @if (is_array($element))
            @foreach ($element as $page => $url)
              @if ($page == $paginator->currentPage())
                <span class="current" aria-current="page">{{ $page }}</span>
              @else
                <a href="{{ $url }}">{{ $page }}</a>
              @endif
            @endforeach
          @endif
        @endforeach
        @if ($paginator->hasMorePages())
          <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Növbəti"><i class="ti ti-chevron-right"></i></a>
        @else
          <span class="disabled" aria-hidden="true"><i class="ti ti-chevron-right"></i></span>
        @endif
      </nav>
    @endif
  </div>
@endif
