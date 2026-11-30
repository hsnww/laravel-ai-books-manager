<x-mail::message>
# {{ __('New message from the contact form') }}

**{{ __('Name') }}:** {{ $contact->name }}<br>
**{{ __('Email') }}:** {{ $contact->email }}<br>
@if ($contact->subject)
**{{ __('Subject') }}:** {{ $contact->subject }}<br>
@endif
**{{ __('Interface language') }}:** {{ $contact->locale }}

<x-mail::panel>
{{ $contact->message }}
</x-mail::panel>

{{ __('Reply to this email to answer the sender directly.') }}

<x-mail::button :url="$adminUrl">
{{ __('Open messages in the dashboard') }}
</x-mail::button>
</x-mail::message>
