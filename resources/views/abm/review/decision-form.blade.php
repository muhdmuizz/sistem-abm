<details class="bid-readiness-details" @if(old('tindakan') === $action) open @endif>
    <summary>@if($action === 'buka')Pintasan Superadmin · @endif{{ $label }}</summary>
    <form class="review-decision-form" data-review-validation method="post" action="{{ route('reviews.decision', $bid->id) }}">
        @csrf
        <input type="hidden" name="versi" value="{{ $version }}">
        <input type="hidden" name="semakan" value="{{ $bid->semakan }}">
        <input type="hidden" name="tindakan" value="{{ $action }}">
        @if($action !== 'muktamad')
            <div class="review-decision-field">
                <label for="review-reason-{{ $action }}">Alasan <span class="required" aria-hidden="true">*</span></label>
                <textarea id="review-reason-{{ $action }}" name="alasan" required maxlength="1000" data-review-required="Nyatakan alasan tindakan." aria-describedby="review-reason-error-{{ $action }}" @if(old('tindakan') === $action && $errors->has('alasan')) aria-invalid="true" @endif>{{ old('tindakan') === $action ? old('alasan') : '' }}</textarea>
                <p id="review-reason-error-{{ $action }}" class="field-error" data-review-field-error @unless(old('tindakan') === $action && $errors->has('alasan')) hidden @endunless>{{ old('tindakan') === $action ? $errors->first('alasan') : '' }}</p>
            </div>
        @endif
        <div class="review-decision-field">
            <label class="check-label"><input name="sahkan" type="checkbox" value="1" required data-review-required="Sahkan tindakan untuk seluruh Bidaan." aria-describedby="review-confirm-error-{{ $action }}" @if(old('tindakan') === $action && $errors->has('sahkan')) aria-invalid="true" @endif> Sahkan tindakan untuk seluruh Bidaan <span class="required" aria-hidden="true">*</span></label>
            <p id="review-confirm-error-{{ $action }}" class="field-error" data-review-field-error @unless(old('tindakan') === $action && $errors->has('sahkan')) hidden @endunless>{{ old('tindakan') === $action ? $errors->first('sahkan') : '' }}</p>
        </div>
        <button class="button {{ $action === 'muktamad' ? 'positive-action' : 'caution' }}" type="submit"><x-abm-action-label :icon="$action === 'muktamad' ? 'shield-check' : ($action === 'buka' ? 'unlock' : 'arrow-left')">{{ $label }}</x-abm-action-label></button>
    </form>
</details>
