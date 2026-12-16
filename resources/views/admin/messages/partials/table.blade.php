{{--
  A list of WhatsApp messages. Parameters:
    $messages       collection or paginator of App\Models\Message
    $canSeeContact  full numbers or masked ones
    $showCustomer   recipient column with the customer's name (default true)
    $showSource     what the message was for (default false)
--}}
@php
  $showCustomer = $showCustomer ?? true;
  $showSource = $showSource ?? false;
@endphp
<table class="crm-table">
  <thead>
    <tr>
      <th>Tarix</th>
      @if ($showCustomer)
        <th>Alıcı</th>
      @endif
      @if ($showSource)
        <th class="hide-sm">Nə üçün</th>
      @endif
      <th>Status</th>
      <th class="hide-sm">Qeyd</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($messages as $message)
      <tr>
        <td class="crm-nowrap">
          {{ \App\Support\Crm\Calendar::dateTime($message->sent_at ?? $message->next_attempt_at ?? $message->created_at) }}
        </td>
        @if ($showCustomer)
          <td>
            @if ($message->customer)
              <a class="crm-name" href="{{ route('admin.customers.show', $message->customer) }}">{{ $message->customer->full_name }}</a>
            @elseif ($message->is_test)
              <span class="crm-name">Test</span>
            @endif
            <span class="crm-sub crm-mono">{{ $canSeeContact ? $message->formattedRecipient() : $message->maskedRecipient() }}</span>
          </td>
        @endif
        @if ($showSource)
          <td class="hide-sm">{{ $message->sourceLabel() }}</td>
        @endif
        <td>
          @include('admin.messages.partials.status', ['status' => $message->status])
          @if ($message->attempts > 1)
            <span class="crm-sub">{{ $message->attempts }} cəhd</span>
          @endif
        </td>
        <td class="hide-sm crm-msg-note">
          @if ($message->problem())
            {{ $message->problem() }}
          @elseif ($message->read_at)
            Oxundu: {{ \App\Support\Crm\Calendar::dateTime($message->read_at) }}
          @elseif ($message->delivered_at)
            Çatdırıldı: {{ \App\Support\Crm\Calendar::dateTime($message->delivered_at) }}
          @elseif ($message->status === \App\Enums\MessageStatus::Queued && $message->next_attempt_at)
            Göndəriləcək: {{ \App\Support\Crm\Calendar::dateTime($message->next_attempt_at) }}
          @endif
        </td>
      </tr>
    @endforeach
  </tbody>
</table>
