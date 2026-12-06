@if(request()->routeIs('reviews.show'))
    <input type="hidden" name="konteks" value="anggaran">
    @foreach(['os' => 'anggaran', 'butiran' => 'butiran', 'versi' => 'versi', 'halaman' => 'page', 'carian' => 'carian', 'susun' => 'susun'] as $name => $key)
        @if(request()->filled($key))
            <input type="hidden" name="konteks_{{ $name }}" value="{{ request()->query($key) }}">
        @endif
    @endforeach
@endif
@if(request()->routeIs('reviews.threads'))
    @foreach(['kembali_os', 'kembali_versi'] as $key)
        @if(request()->filled($key))
            <input type="hidden" name="{{ $key }}" value="{{ request()->query($key) }}">
        @endif
    @endforeach
@endif
