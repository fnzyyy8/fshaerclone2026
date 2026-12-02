{{--
  Camera button for a photo slot inside an Alpine x-for over photoDefs (`ph`).
  Shown only for "Foto ..." slots, never for "Scan ..." slots.
  Requires <x-geo-camera /> and ...GeoCamera.alpineMixin() on the component.
--}}
<template x-if="isCameraSlot(ph)">
  <button type="button" @click.stop="openCamera(ph)" :disabled="!customer || !reff || cameraBusy"
    class="mt-2 inline-flex items-center gap-2 px-3 py-1.5 text-xs font-medium bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
    <i class="fas fa-camera"></i>
    <span>Ambil Foto (Kamera + Lokasi)</span>
  </button>
</template>
