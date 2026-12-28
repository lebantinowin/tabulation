<div class="form-group">
    <label for="image">Profile Picture</label>
    @if(!empty($contestant?->image))
        <img src="{{ $contestant->image_url }}" alt="Current photo of {{ $contestant->name }}"
             class="img-thumbnail" style="display: block; max-width: 200px; margin-bottom: .5rem;">
    @endif
    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif"
           data-contestant-photo data-max-bytes="{{ \App\Models\Contestant::PHOTO_LIMIT_KB * 1024 }}"
           aria-describedby="photo-help photo-status">
    <small id="photo-help" class="text-muted">
        Large JPG, PNG and WebP photos are resized automatically to fit 2 MB. GIFs must be 2 MB or smaller.
    </small>
    <div id="photo-status" role="status" aria-live="polite" style="margin-top: .4rem; font-size: .9rem;">
        @error('image')<span style="color: var(--color-danger)">{{ $message }}</span>@enderror
    </div>
    <button type="button" id="clear-photo" hidden>Clear selection</button>
</div>
