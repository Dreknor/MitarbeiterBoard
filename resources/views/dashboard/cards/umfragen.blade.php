{{-- Dashboard-Karte „Offene Umfragen“ (UmfragenComposer) --}}
@if($offeneUmfragen->isEmpty())
    <div data-card-empty="true" class="px-4 py-8 text-center text-gray-400 text-sm">
        <i class="fas fa-poll text-2xl mb-2 block opacity-40"></i>
        Keine offenen Umfragen
    </div>
@else
    <div class="divide-y divide-gray-100">
        @foreach($offeneUmfragen as $umfrage)
            <a href="{{ route('umfragen.show', $umfrage) }}" class="flex items-start gap-3 px-4 py-3 hover:bg-gray-50 no-underline">
                <div class="flex items-center justify-center w-9 h-9 rounded-lg shrink-0 {{ $umfrage->anonym ? 'bg-violet-50 text-violet-600' : 'bg-blue-50 text-blue-600' }}">
                    <i class="fas {{ $umfrage->anonym ? 'fa-user-secret' : 'fa-poll' }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="text-sm text-gray-800 font-medium truncate">{{ $umfrage->titel }}</div>
                    <div class="text-xs text-gray-500 truncate">
                        {{ $umfrage->theme?->theme }}
                        @if($umfrage->theme?->group) · {{ $umfrage->theme->group->name }} @endif
                    </div>
                </div>
                @if($umfrage->ende_at)
                    <span class="shrink-0 inline-flex items-center px-1.5 py-0.5 rounded-full text-xs font-medium {{ $umfrage->ende_at->lessThan(now()->addDay()) ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600' }}">
                        bis {{ $umfrage->ende_at->format('d.m.') }}
                    </span>
                @endif
            </a>
        @endforeach
    </div>
@endif
