<x-mail::message>
{{-- Ver1heim: Texte kommen vollständig aus den Mail-Vorlagen (Admin → E-Mail-Vorlagen). --}}
@if (! empty($greeting))
# {{ $greeting }}

@endif
{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

@if (! empty($salutation))
{{ $salutation }}
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
Falls der Button „{{ $actionText }}“ nicht funktioniert, kopiere diesen Link in deinen Browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
