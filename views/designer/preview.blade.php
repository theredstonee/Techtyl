@extends('templates/wrapper', [
    'css' => ['body' => 'bg-neutral-800'],
])

@section('head')
    <script src="/extensions/{identifier}/designer/preview-path.js?v={{ $assetVersion }}" data-path="{{ $previewPath }}"></script>
    <script src="/extensions/{identifier}/designer/receiver.js?v={{ $assetVersion }}" defer></script>
    <script src="/extensions/{identifier}/backdrop.js?v={version}" defer></script>
@endsection

@if ($guest)
    @section('user-data')
        @if (!empty($siteConfiguration))
            <script>
                window.SiteConfiguration = @json($siteConfiguration);
            </script>
        @endif
    @endsection
@endif

@section('container')
    <div id="modal-portal"></div>
    <div id="app"></div>
@endsection
