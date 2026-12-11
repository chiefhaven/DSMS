@extends('layouts.backend')

@section('content')
<div class="bg-body-light">
    <div class="content content-full">
        <h1 class="fs-3 fw-semibold my-2">Notification templates</h1>
    </div>
</div>

<div class="content content-full">
    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        @foreach ($categories as $category)
            @php($categoryIndex = $loop->index)
            <div class="col-12">
                <div class="block block-rounded mb-0">
                    <div class="block-header block-header-default">
                        <h3 class="block-title">{{ $category['label'] }}</h3>
                    </div>
                    <ul class="nav nav-tabs nav-tabs-block" role="tablist">
                        @if ($category['sms'])
                            <li class="nav-item">
                                <button class="nav-link active" id="category-{{ $categoryIndex }}-sms-tab" data-bs-toggle="tab" data-bs-target="#category-{{ $categoryIndex }}-sms-pane" role="tab" aria-controls="category-{{ $categoryIndex }}-sms-pane" aria-selected="true">SMS</button>
                            </li>
                        @endif
                        @if ($category['email'])
                            <li class="nav-item">
                                <button class="nav-link {{ $category['sms'] ? '' : 'active' }}" id="category-{{ $categoryIndex }}-email-tab" data-bs-toggle="tab" data-bs-target="#category-{{ $categoryIndex }}-email-pane" role="tab" aria-controls="category-{{ $categoryIndex }}-email-pane" aria-selected="{{ $category['sms'] ? 'false' : 'true' }}">Email</button>
                            </li>
                        @endif
                    </ul>
                    <div class="block-content tab-content">
                        @if ($category['sms'])
                            <div class="tab-pane fade active show" id="category-{{ $categoryIndex }}-sms-pane" role="tabpanel" aria-labelledby="category-{{ $categoryIndex }}-sms-tab">
                                @can('edit notification templates')
                                    <form class="js-notification-template-form" method="POST" action="{{ route('update_notification_templates', $category['sms']['id'] ?? $category['sms']['type']) }}">
                                        @csrf
                                        <div class="mb-4">
                                            <label class="form-label" for="sms-{{ $categoryIndex }}">SMS message</label>
                                            <textarea class="form-control" id="sms-{{ $categoryIndex }}" name="body" rows="4" maxlength="5000">{{ $category['sms']['body'] }}</textarea>
                                            @if ($category['sms']['tags'])
                                                <div class="form-text">Available tags: {{ implode(', ', array_map(fn ($tag) => '{'.$tag.'}', $category['sms']['tags'])) }}</div>
                                            @endif
                                        </div>
                                        <div class="text-end py-3">
                                            <button type="submit" class="btn btn-primary">Save template</button>
                                        </div>
                                    </form>
                                @else
                                    <h4 class="fs-sm fw-semibold">SMS message</h4>
                                    <p class="text-muted text-break">{{ $category['sms']['body'] ?: 'Uses the built-in message until customized.' }}</p>
                                @endcan
                            </div>
                        @endif
                        @if ($category['email'])
                            <div class="tab-pane fade {{ $category['sms'] ? '' : 'active show' }}" id="category-{{ $categoryIndex }}-email-pane" role="tabpanel" aria-labelledby="category-{{ $categoryIndex }}-email-tab">
                                @can('edit notification templates')
                                    <form class="js-notification-template-form" method="POST" action="{{ route('update_notification_templates', $category['email']['id'] ?? $category['email']['type']) }}">
                                        @csrf
                                        <div class="row g-3">
                                            <div class="col-12 col-lg-6">
                                                <label class="form-label" for="email-subject-{{ $categoryIndex }}">Email subject</label>
                                                <input class="form-control" id="email-subject-{{ $categoryIndex }}" name="email_subject" value="{{ $category['email']['email_subject'] }}" maxlength="255">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="email-body-{{ $categoryIndex }}">Email body</label>
                                                <textarea class="form-control" id="email-body-{{ $categoryIndex }}" name="email_body" rows="8">{{ $category['email']['email_body'] }}</textarea>
                                            </div>
                                            @if ($category['email']['email_tags'])
                                                <div class="col-12">
                                                    <div class="form-text">Available tags: {{ implode(', ', array_map(fn ($tag) => '{'.$tag.'}', $category['email']['email_tags'])) }}</div>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="text-end py-3">
                                            <button type="submit" class="btn btn-primary">Save template</button>
                                        </div>
                                    </form>
                                @else
                                    <h4 class="fs-sm fw-semibold">Email template</h4>
                                    <p class="text-muted">Subject: {{ $category['email']['email_subject'] ?: 'Built-in subject' }}</p>
                                    <p class="text-muted text-break">Body: {{ $category['email']['email_body'] ?: 'Built-in message' }}</p>
                                @endcan
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection

@section('js_after')
    <script>
        document.querySelectorAll('.js-notification-template-form').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();

                const button = form.querySelector('button[type="submit"]');
                if (!button || button.disabled) return;

                button.disabled = true;
                button.textContent = 'Saving...';

                try {
                    const response = await axios.post(form.action, new FormData(form), {
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    });

                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: response.data.message || 'Notification template saved.',
                        showConfirmButton: false,
                        timer: 2500
                    });
                } catch (error) {
                    const validationErrors = Object.values(error.response?.data?.errors || {}).flat();
                    const message = validationErrors.join(' ') || error.response?.data?.message
                        || 'Unable to save the notification template.';

                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'error',
                        title: message,
                        showConfirmButton: false,
                        timer: 5000
                    });
                } finally {
                    button.disabled = false;
                    button.textContent = 'Save template';
                }
            });
        });
    </script>
@endsection
