@php
    $user = Auth::user();
    $unreadNotificationsCount = $user
        ? ($user->relationLoaded('unreadNotifications')
            ? $user->getRelation('unreadNotifications')->count()
            : $user->unreadNotifications()->count())
        : 0;
@endphp

<a href="{{ route('notifications.index') }}"
   class="btn btn-alt-secondary position-relative notification-bell"
   title="View notifications"
   aria-label="View notifications">
    @if($unreadNotificationsCount > 0)
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
              style="font-size: 12px; padding: 0.3em 0.6em;"
              aria-label="{{ $unreadNotificationsCount }} unread notifications">
            {{ $unreadNotificationsCount }}
        </span>
    @endif
    <i class="fa fa-fw fa-bell" aria-hidden="true"></i>
</a>
