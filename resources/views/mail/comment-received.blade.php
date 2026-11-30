<x-mail::message>
# {{ $comment->status === 'pending' ? __('A new comment awaits review') : __('A new comment was published') }}

**{{ __('Book') }}:** [{{ $bookTitle }}]({{ $bookUrl }})<br>
**{{ __('Reader') }}:** {{ $comment->user->name }} ({{ $comment->user->email }})<br>
**{{ __('Language') }}:** {{ $comment->language }}

<x-mail::panel>
{{ $comment->body }}
</x-mail::panel>

<x-mail::button :url="$adminUrl">
{{ $comment->status === 'pending' ? __('Review comments') : __('Open comments in the dashboard') }}
</x-mail::button>
</x-mail::message>
