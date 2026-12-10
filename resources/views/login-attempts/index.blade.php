@extends('layouts.backend')

@section('content')
    <div class="bg-body-light">
        <div class="content content-full">
            <h1 class="fs-3 fw-semibold my-2 my-sm-3">Login activity</h1>
        </div>
    </div>

    <div class="content content-full">
        <div class="block block-rounded block-bordered">
            <div class="block-header block-header-default">
                <h2 class="block-title">Recent login attempts</h2>
            </div>
            <div class="block-content block-content-full fs-sm p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-vcenter align-middle mb-0">
                        <thead class="bg-body-light">
                            <tr class="text-uppercase fs-xs text-muted">
                                <th>Login</th>
                                <th>Status</th>
                                <th>Reason</th>
                                <th>Channel</th>
                                <th>IP address</th>
                                <th>Browser</th>
                                <th>Last login / attempt</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($loginAttempts as $attempt)
                                <tr>
                                    <td class="fw-semibold">{{ $attempt->login }}</td>
                                    <td>
                                        <span class="badge {{ $attempt->status === 'success' ? 'bg-success' : ($attempt->status === 'failed' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                            {{ ucfirst($attempt->status) }}
                                        </span>
                                    </td>
                                    <td>{{ str_replace('_', ' ', $attempt->reason ?? '—') }}</td>
                                    <td>{{ strtoupper($attempt->channel) }}</td>
                                    <td>{{ $attempt->ip_address ?? '—' }}</td>
                                    <td>{{ $attempt->browser }}</td>
                                    <td class="text-nowrap">{{ $attempt->created_at->format('Y-m-d H:i:s') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No login activity has been captured yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($loginAttempts->hasPages())
                    <div class="block-content block-content-full border-top">
                        {{ $loginAttempts->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
