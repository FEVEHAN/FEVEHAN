{{-- What the last form did (a redirect's session('status') and session('warning')), once, at the top of the content. --}}
@if (session('status'))
              <x-alert kind="success" role="status">{{ session('status') }}</x-alert>
@endif
@if (session('warning'))
              <x-alert kind="warning" role="status">{{ session('warning') }}</x-alert>
@endif
