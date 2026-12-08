@props(['messages'])

<div class="support-thread" aria-label="Support conversation">
    @foreach ($messages as $message)
        <article class="support-message {{ $message->author_type === 'platform' ? 'support-message-platform' : 'support-message-restaurant' }}">
            <header>
                <strong>{{ $message->author_type === 'platform' ? 'Tableleaf support' : ($message->author?->name ?? 'Restaurant team') }}</strong>
                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('M j, Y g:i a') }}</time>
            </header>
            <div class="support-message-body">{{ $message->body }}</div>
        </article>
    @endforeach
</div>
