<details class="bid-readiness-details" @if(old('tindakan') === $action) open @endif>
    <summary>@if($action === 'buka')Pintasan Superadmin · @endif{{ $label }}</summary>
    <form method="post" action="{{ route('reviews.decision', $bid->id) }}">
        @csrf
        <input type="hidden" name="versi" value="{{ $version }}">
        <input type="hidden" name="semakan" value="{{ $bid->semakan }}">
        <input type="hidden" name="tindakan" value="{{ $action }}">
        @if($action !== 'muktamad')
            <label>Alasan <textarea name="alasan" required maxlength="1000">{{ old('alasan') }}</textarea></label>
        @endif
        <label><input name="sahkan" type="checkbox" value="1" required> Sahkan tindakan untuk seluruh Bidaan</label>
        <button class="button {{ $action === 'muktamad' ? 'positive-action' : 'caution' }}" type="submit"><x-abm-action-label :icon="$action === 'muktamad' ? 'shield-check' : ($action === 'buka' ? 'unlock' : 'arrow-left')">{{ $label }}</x-abm-action-label></button>
    </form>
</details>
