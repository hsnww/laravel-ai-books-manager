<x-mail::message>
# {{ __('Confirm your subscription') }}

{{ __('You asked to receive the :site newsletter in :language. Press the button to confirm your email address.', ['site' => \App\Support\Site::name(), 'language' => $languageName]) }}

<x-mail::button :url="$url">
{{ __('Confirm subscription') }}
</x-mail::button>

{{ __('If you did not ask for this, ignore this email and you will not be subscribed. The link is valid for 7 days.') }}
</x-mail::message>
