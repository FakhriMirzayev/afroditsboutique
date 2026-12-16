@foreach (['status' => 'ok', 'success' => 'ok', 'warning' => 'warn', 'error' => 'err'] as $flashKey => $flashClass)
  @if (session($flashKey) && is_string(session($flashKey)))
    <div class="crm-flash {{ $flashClass }}" role="{{ $flashClass === 'err' ? 'alert' : 'status' }}">
      <i class="ti {{ $flashClass === 'ok' ? 'ti-circle-check' : 'ti-alert-triangle' }}"></i>
      <span>{{ session($flashKey) }}</span>
    </div>
  @endif
@endforeach

@if ($errors->any())
  <div class="crm-flash err" role="alert">
    <i class="ti ti-alert-triangle"></i>
    <div>
      Yadda saxlanılmadı — aşağıdakı xanaları yoxlayın:
      <ul>
        @foreach ($errors->all() as $message)
          <li>{{ $message }}</li>
        @endforeach
      </ul>
    </div>
  </div>
@endif
