{{-- “Yardım mı Lazım?” beside an order, a return or a subscription (pages_account._help_card): the contact form with the number filled in, WhatsApp. --}}
                  <section class="card card--subtle stack stack--sm" aria-labelledby="sm-help">
                    <h2 class="title-sm" id="sm-help">{{ __('Yardım mı Lazım?') }}</h2>
                    <p class="text-sm text-secondary">{{ __('Sipariş numaranız mesaja kendiliğinden eklenir; ortalama yanıt 4 saat.') }}</p>
                    <div class="cluster cluster--xs"><x-button size="sm" :href="route('contact', ['topic' => 'order', 'order_number' => strtolower($number)])">{{ __('Bize Yaz') }}</x-button>@if (filled(config('shop.company.whatsapp')))<x-button variant="tertiary" size="sm" icon-start="whatsapp" :href="config('shop.company.whatsapp')">{{ __('WhatsApp') }}</x-button>@endif</div>
                  </section>
