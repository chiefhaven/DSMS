@extends('layouts.backend')

@section('content')
    <div class="bg-body-light">
      <div class="content content-full">
        <div class="d-flex flex-sm-row justify-content-sm-between align-items-sm-center">
          <h1 class="flex-grow-1 fs-3 fw-semibold my-2 my-sm-3">Notifications</h1>
          <nav class="flex-shrink-0 my-2 my-sm-0 ms-sm-3">
            <form action="{{ route('notifications.markAllRead', [], false) }}" method="POST">
              @csrf
              @method('PATCH')
              <button type="submit" class="btn btn-alt-primary notification-page-mark-all">
                <i class="fa fa-check-double me-2" aria-hidden="true"></i>
                Mark all as read
              </button>
            </form>
          </nav>
        </div>
      </div>
    </div>

    <div class="content content-full notification-page">
      <div class="block block-rounded block-bordered notification-center mb-0" id="groupNotifications" v-cloak
           data-load-url="{{ route('notifications.loadNotications', [], false) }}"
           data-read-url="{{ route('notifications.read', ['notificationId' => '__notification__'], false) }}">
        <div class="block-header block-header-default notification-toolbar">
          <h3 class="block-title">Inbox</h3>
          <div class="btn-group btn-group-sm" role="group" aria-label="Notification filters">
            <button type="button"
                    class="btn notification-filter"
                    :class="activeFilter === 'all' ? 'btn-primary' : 'btn-alt-secondary'"
                    :aria-pressed="activeFilter === 'all'"
                    @click="selectReadFilter('all')">
              All <span class="badge rounded-pill ms-1"
                        :class="activeFilter === 'all' ? 'bg-white text-primary' : 'bg-body-light text-muted'">
                @{{ notificationCounts.all }}
              </span>
            </button>
            <button type="button"
                    class="btn notification-filter"
                    :class="activeFilter === 'unread' ? 'btn-primary' : 'btn-alt-secondary'"
                    :aria-pressed="activeFilter === 'unread'"
                    @click="selectReadFilter('unread')">
              Unread <span class="badge rounded-pill ms-1"
                           :class="activeFilter === 'unread' ? 'bg-white text-primary' : 'bg-body-light text-muted'">
                @{{ notificationCounts.unread }}
              </span>
            </button>
          </div>
          <div class="notification-category-filters" role="group" aria-label="Filter by notification category">
            <button type="button"
                    class="btn btn-sm notification-category-filter"
                    :class="activeCategory === 'all' ? 'btn-primary' : 'btn-alt-secondary'"
                    :aria-pressed="activeCategory === 'all'"
                    @click="selectCategory('all')">
                      All
                    <span v-if="notificationCounts.unread > 0"
                          class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-category-badge">
                @{{ notificationCounts.unread }}
              </span>
            </button>
            <button v-for="category in notificationCategories" :key="category" type="button"
                    class="btn btn-sm notification-category-filter"
                    :class="activeCategory === category ? 'btn-primary' : 'btn-alt-secondary'"
                    :aria-pressed="activeCategory === category"
                    @click="selectCategory(category)">
              @{{ category }}
              <span v-if="notificationCounts[category] > 0"
                    class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-category-badge">
                @{{ notificationCounts[category] }}
              </span>
            </button>
          </div>
        </div>

        <div class="block-content p-0 notification-list-wrap">
          <div v-if="isLoading" class="notifications-list" aria-busy="true" aria-label="Loading notifications">
            <article v-for="n in 5" :key="n" class="list-group-item notification-card notification-skeleton-card" aria-hidden="true">
              <div class="notification-skeleton notification-skeleton-icon"></div>
              <div class="notification-card-copy">
                <div class="notification-skeleton notification-skeleton-title"></div>
                <div class="notification-skeleton notification-skeleton-body"></div>
                <div class="notification-skeleton notification-skeleton-meta"></div>
              </div>
            </article>
          </div>

          <div v-else>
            <div v-if="groupedNotifications.length > 0">
              <div class="notifications-list" @scroll="loadMoreNotifications">
                <section v-for="group in groupedNotifications" :key="group.category" class="notification-category-group">
                  <h4 class="notification-category-heading">@{{ group.category }}</h4>
                  <article v-for="notification in group.notifications" :key="notification.id"
                           class="list-group-item list-group-item-action notification-card"
                           :class="{ 'is-unread': !notification.read_at }"
                           @click="markAsRead(notification)">
                    <div class="notification-card-icon bg-body-light text-primary">
                      <i class="fa fa-bell" aria-hidden="true"></i>
                    </div>
                    <div class="notification-card-copy">
                      <div class="notification-card-title-row">
                        <strong>@{{ notification.data.title || 'Notification' }}</strong>
                        <span v-if="!notification.read_at" class="badge bg-primary notification-card-new">New</span>
                      </div>
                      <p>@{{ notification.data.body || 'You have a new update.' }}</p>
                      <small>@{{ timeAgo(notification.created_at) }}</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-alt-secondary notification-card-open" aria-label="Open notification">
                      <i class="fa fa-chevron-right" aria-hidden="true"></i>
                    </button>
                  </article>
                </section>

                <article v-if="isLoadingMore" v-for="n in 2" :key="`loading-${n}`"
                         class="list-group-item notification-card notification-skeleton-card" aria-hidden="true">
                  <div class="notification-skeleton notification-skeleton-icon"></div>
                  <div class="notification-card-copy">
                    <div class="notification-skeleton notification-skeleton-title"></div>
                    <div class="notification-skeleton notification-skeleton-body"></div>
                    <div class="notification-skeleton notification-skeleton-meta"></div>
                  </div>
                </article>
                <div v-else-if="allLoaded && notifications.length > 0" class="notification-end">
                  You are all caught up
                </div>
              </div>
            </div>

            <div v-else class="notification-empty-state">
              <div class="notification-empty-icon bg-body-light text-primary rounded-circle">
                <i class="fa fa-bell-slash" aria-hidden="true"></i>
              </div>
              <h2 class="h5 fw-semibold">@{{ activeFilter === 'unread' ? 'No unread notifications' : activeCategory === 'all' ? 'No notifications yet' : `No ${activeCategory.toLowerCase()} notifications` }}</h2>
              <p class="text-muted">@{{ activeFilter === 'unread' ? 'You have reviewed all your updates.' : activeCategory === 'all' ? 'New updates will appear here.' : 'Try another category or view all categories.' }}</p>
            </div>
          </div>
        </div>
      </div>
    </div>

    <script>

        const sendGroupNotification = createApp({
          setup() {
            const root = document.getElementById('groupNotifications');
            const loadUrl = root.dataset.loadUrl;
            const readUrl = root.dataset.readUrl;
            const notificationCategories = @json($notificationCategories);
            const notificationCounts = @json($notificationCounts);
            const notifications = ref([]);
            const isLoading = ref(false);
            const page = ref(1);
            const allLoaded = ref(false);
            const isLoadingMore = ref(false);
            const activeFilter = ref('all');
            const activeCategory = ref('all');
            let latestLoadRequest = 0;

            const loadNotifications = async (loadPage = 1) => {
                const requestId = ++latestLoadRequest;
                if(loadPage === 1) {
                  isLoading.value = true;
                } else {
                  isLoadingMore.value = true;
                }
                try {
                  const response = await axios.get(loadUrl, {
                    params: {
                      page: loadPage,
                      category: activeCategory.value,
                      unread: activeFilter.value === 'unread' ? 1 : 0
                    }
                  });
                  if (requestId !== latestLoadRequest) {
                    return;
                  }
                  if(loadPage === 1){
                    notifications.value = response.data;
                  } else {
                    notifications.value.push(...response.data);
                  }
                  allLoaded.value = response.data.length < 10;
                  page.value = loadPage;
                } catch (error) {
                  if (requestId === latestLoadRequest) {
                    showError('Failed to load notifications', error.message);
                  }
                } finally {
                  if (requestId === latestLoadRequest) {
                    isLoading.value = false;
                    isLoadingMore.value = false;
                  }
                }
              };

            const selectCategory = (category) => {
              if (category === activeCategory.value) {
                return;
              }

              activeCategory.value = category;
              notifications.value = [];
              page.value = 1;
              allLoaded.value = false;
              loadNotifications();
            };

            const selectReadFilter = (filter) => {
              if (filter === activeFilter.value) {
                return;
              }

              activeFilter.value = filter;
              notifications.value = [];
              page.value = 1;
              allLoaded.value = false;
              loadNotifications();
            };

            onMounted(() => {
              nextTick(() => loadNotifications());
            });

            const markAsRead = async (notification) => {
              NProgress.start();
              try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

                const notificationReadUrl = readUrl.replace('__notification__', encodeURIComponent(notification.id));
                await axios.patch(notificationReadUrl, { api: true }, {
                  headers: { 'X-CSRF-TOKEN': csrfToken }
                });

                window.location.href = notification.data.url || '/';

              } catch (error) {
                console.log(error);
                showError('Error', 'Something wrong happened.');
              } finally {
                NProgress.done();
              }
            };

            const timeAgo = (date) => {
              return dayjs(date).fromNow();
            };

            const showError = (
              message,
              detail,
              { confirmText = 'OK', icon = 'error' } = {}
            ) => {
              return Swal.fire({
                icon,
                title: message,
                text: detail,
                confirmButtonText: confirmText,
              });
            };

            const loadMoreNotifications = (event) => {
                const container = event.target;
                if (
                  container.scrollTop + container.clientHeight >= container.scrollHeight - 120 &&
                  !isLoadingMore.value &&
                  !allLoaded.value
                ) {
                  loadNotifications(page.value + 1);
                }
            };

            const filteredNotifications = computed(() =>
              activeFilter.value === 'unread'
                ? notifications.value.filter(notification => !notification.read_at)
                : notifications.value
            );
            const groupedNotifications = computed(() => {
              const groups = new Map();
              filteredNotifications.value.forEach(notification => {
                const category = notification.category || 'Other';
                if (!groups.has(category)) {
                  groups.set(category, []);
                }
                groups.get(category).push(notification);
              });

              return Array.from(groups, ([category, groupedItems]) => ({
                category,
                notifications: groupedItems
              }));
            });

            return {
              notifications,
              activeFilter,
              activeCategory,
              notificationCategories,
              notificationCounts,
              selectCategory,
              selectReadFilter,
              groupedNotifications,
              timeAgo,
              markAsRead,
              isLoading,
              loadMoreNotifications,
              isLoadingMore,
              allLoaded
            };
          }
        });

        sendGroupNotification.mount('#groupNotifications');
    </script>
<!-- END Hero -->
@endsection
