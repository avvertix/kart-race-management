@can('delete', $promoCode)
    <form method="POST" action="{{ route('promo-codes.destroy', $promoCode) }}" class="inline" onsubmit="return confirm({{ Js::from(__('Revoke the promo code :code? Nobody will be able to claim it until it is restored.', ['code' => $promoCode->code])) }})">
        @csrf
        @method('DELETE')
        <button type="submit" class="text-sm font-medium text-orange-600 hover:text-orange-900">{{ __('Revoke') }}<span class="sr-only">, {{ $promoCode->code }}</span></button>
    </form>
@endcan
@can('restore', $promoCode)
    <form method="POST" action="{{ route('promo-codes.restore', $promoCode) }}" class="inline">
        @csrf
        <button type="submit" class="text-sm font-medium text-orange-600 hover:text-orange-900">{{ __('Restore') }}<span class="sr-only">, {{ $promoCode->code }}</span></button>
    </form>
@endcan
