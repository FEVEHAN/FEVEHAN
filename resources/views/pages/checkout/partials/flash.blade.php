{{-- What the last form did, once, above the cart and the checkout: session('status') (added, updated, a code used), session('warning') (sold out, “Tekrar Satın Al”) and the cart's own error (an order the stock or a code no longer allowed). --}}
@if (session('status'))
  <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (session('warning'))
  <x-alert kind="warning" role="status">{{ session('warning') }}</x-alert>
@endif
@if ($errors->hasAny(['cart', 'restore', 'use_points', 'samples', 'items.*']))
  <x-alert kind="danger" role="alert">{{ $errors->first('cart') ?: ($errors->first('restore') ?: ($errors->first('use_points') ?: ($errors->first('samples') ?: $errors->first('items.*')))) }}</x-alert>
@endif
