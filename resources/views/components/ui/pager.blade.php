@props(['paginator', 'label' => 'Pages', 'options' => [25, 50, 100]])

{{-- Page links plus a rows-per-page choice. Shown once there is more than the smallest page size. --}}
@if($paginator->total() > min($options))
    <nav {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 px-4 py-2 border-t sm:px-5 border-neutral-200']) }}
         aria-label="{{ $label }}" data-pager>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p class="text-base text-neutral-700">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</p>
            <form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2 text-sm text-neutral-600" data-per-page>
                @foreach(request()->except(['page', 'per_page']) as $name => $value)
                    @if(is_array($value))
                        @foreach($value as $item)
                            <input type="hidden" name="{{ $name }}[]" value="{{ $item }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label for="per-page" class="shrink-0">Rows per page</label>
                <select id="per-page" name="per_page" onchange="this.form.submit()"
                        class="min-h-[40px] rounded-md border border-neutral-300 bg-white px-2.5 py-2 text-sm text-neutral-800 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30">
                    @foreach($options as $option)
                        <option value="{{ $option }}" @selected($paginator->perPage() === $option)>{{ $option }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="px-3 py-2 border rounded-md border-neutral-300">Apply</button></noscript>
            </form>
        </div>
        @if($paginator->hasPages())
            <div class="flex items-center gap-2">
                @foreach([
                    ['First', $paginator->onFirstPage() ? null : $paginator->url(1), 'nofollow'],
                    ['Previous', $paginator->previousPageUrl(), 'prev'],
                    ['Next', $paginator->nextPageUrl(), 'next'],
                    ['Last', $paginator->hasMorePages() ? $paginator->url($paginator->lastPage()) : null, 'nofollow'],
                ] as [$pagerLabel, $url, $rel])
                    @if($url)
                        <a href="{{ $url }}" rel="{{ $rel }}" class="row-action text-base">{{ $pagerLabel }}</a>
                    @else
                        <span aria-disabled="true"
                              class="inline-flex min-h-[40px] items-center rounded-md border border-neutral-200 bg-neutral-50 px-3 py-2 text-base font-semibold text-neutral-400">{{ $pagerLabel }}</span>
                    @endif
                @endforeach
            </div>
        @endif
    </nav>
@endif
