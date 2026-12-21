<x-line-item :line="$line" :discount-rate="$discountRate" livewire="line" :removed="$removed && $snapshot ? $name : null" :restore="(string) $lineId" wire:loading.attr="aria-busy" />
