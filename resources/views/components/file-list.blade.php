{{-- ui.file_list: chosen or uploaded files. Each file: name, meta (the size, or the upload percentage 0–100 while uploading), state (uploading, error or empty) and error; arrays or objects. Every row's remove button says the file's name. --}}
@use('App\View\Components\Support\Attributes')
@props([
    'files' => [],
])
<ul class="{{ Attributes::classes($attributes, ['file-list']) }}" role="list"{{ Attributes::tail($attributes->except('class')) }}>@foreach ($files as $file)
@php
    $fileName = (string) data_get($file, 'name', '');
    $fileMeta = data_get($file, 'meta');
    $fileState = data_get($file, 'state');
    $fileError = data_get($file, 'error');
    $uploading = $fileState === 'uploading';
    $filePercent = $uploading ? percent(is_numeric($fileMeta) ? $fileMeta + 0 : 0) : null;
@endphp
<li @class(['file-list__item', "file-list__item--{$fileState}" => filled($fileState)])><x-icon name="image" class="file-list__icon" /><span class="file-list__body"><span class="file-list__name">{{ $fileName }}</span><span class="file-list__meta">@if ($uploading){{ __('Yükleniyor, :percent', ['percent' => $filePercent]) }}@else{{ $fileMeta }}@endif</span>@if ($uploading)<progress class="progress__bar file-list__progress" max="100" value="{{ $fileMeta }}" aria-label="{{ __(':name yükleniyor', ['name' => $fileName]) }}">{{ $filePercent }}</progress>@endif
@if ($fileState === 'error')<span class="field__message field__message--error"><x-icon name="alert" />{{ $fileError }}</span>@endif
</span><x-icon-button icon="close" :label="__(':name dosyasını kaldır', ['name' => $fileName])" size="sm" class="file-list__remove" /></li>@endforeach
</ul>