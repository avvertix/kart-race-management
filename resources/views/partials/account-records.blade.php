{{-- What happens to the enrollments and licences of an account when it is deleted. Expects $records, an AccountRecords. --}}
@if ($records->underReview()->isNotEmpty())
    <div class="rounded-md border border-orange-300 bg-orange-50 p-3 text-sm text-zinc-800">
        <p class="font-medium">{{ __('A payment proof waits for the organizer\'s review: the account can be deleted once it is confirmed or rejected.') }}</p>
        <ul class="mt-2 list-disc pl-5">
            @foreach ($records->underReview() as $description)
                <li>{{ $description }}</li>
            @endforeach
        </ul>
    </div>
@else
    @if ($records->lost()->isNotEmpty())
        <div class="space-y-3 rounded-md border border-orange-300 bg-orange-50 p-3 text-sm text-zinc-800">
            <p class="font-medium">{{ __('These stay with the organizer and can no longer be recovered from an account, refunds included:') }}</p>
            @foreach ($records->lost() as $kind => $descriptions)
                <div>
                    <p class="font-medium">{{ $kind }}</p>
                    <ul class="list-disc pl-5">
                        @foreach ($descriptions as $description)
                            <li>{{ $description }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif

    @if ($records->hasSomethingToClose())
        <p class="text-sm text-zinc-600">{{ __('What is still open and not paid is closed: enrollments are withdrawn and their race numbers become free, licence requests are closed and their documents deleted, licences not issued here are removed.') }}</p>
    @endif
@endif
