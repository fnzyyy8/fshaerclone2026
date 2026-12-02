{{--
  Loads the reusable GeoCamera module (public/js/geo-camera.js) and sets the
  logged-in worker's full name for the photo watermark.

  Usage: place <x-geo-camera /> inside @push('scripts') before the page script,
  then spread ...GeoCamera.alpineMixin() into the Alpine component and include
  @include('components.geo-camera-button') in each photo slot.
--}}
@once
  <script src="{{ asset('js/geo-camera.js') }}?v={{ @filemtime(public_path('js/geo-camera.js')) }}"></script>
  <script>
    GeoCamera.configure({
      workerName: @json(auth()->user()?->full_name ?: auth()->user()?->name ?: auth()->user()?->username ?: ''),
    });
  </script>
@endonce
