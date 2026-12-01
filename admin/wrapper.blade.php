@php
  $techtylDesign = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Design::fromStored(
    app(\Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary::class)
      ->dbGet(\Pterodactyl\BlueprintFramework\Extensions\{identifier}\Design::TABLE, \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Design::RECORD, '{}')
  );
  $techtylAttributes = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Design::attributes($techtylDesign);
@endphp
<style id="techtyl-vars">{!! \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Design::toCss($techtylDesign) !!}</style>
<script id="techtyl-attributes" type="application/json">@json($techtylAttributes)</script>
<script src="/extensions/{identifier}/techtyl.js?v={version}" defer></script>
@if (!request()->routeIs('admin.index'))
<style>#techtyl-backdrop{position:fixed;inset:0;z-index:-1;pointer-events:none}</style>
<div id="techtyl-backdrop" aria-hidden="true"></div>
<script src="/extensions/{identifier}/backdrop.js?v={version}" defer></script>
@endif
@if (request()->routeIs('admin.index'))
  @php
    $techtylOverview = \Pterodactyl\BlueprintFramework\Extensions\{identifier}\Overview\Overview::render();
  @endphp
  @if ($techtylOverview !== null)
    {!! $techtylOverview !!}
    <script src="/extensions/{identifier}/admin/overview.js?v={version}"></script>
  @endif
@endif
