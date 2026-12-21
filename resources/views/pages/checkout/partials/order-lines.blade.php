{{-- A placed order's products in the summary's compact form (pages_checkout.py › order_lines). --}}
<ul class="line-items line-items--compact" role="list">@foreach (\App\Domain\Returns\OrderLines::for($order) as $line)<x-line-item :line="$line" :controls="false" compact />@endforeach</ul>
