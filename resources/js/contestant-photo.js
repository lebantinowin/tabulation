const maxEdge = 2048;

function encode(canvas, type, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Cannot encode image')), type, quality);
    });
}

async function resizePhoto(file, limit) {
    const url = URL.createObjectURL(file);
    const image = new Image();
    const canvas = document.createElement('canvas');
    try {
        image.src = url;
        await image.decode();
        const longest = Math.max(image.naturalWidth, image.naturalHeight);
        if (!longest) throw new Error('Empty image');

        // Keep the aspect ratio and preserve transparency for PNG and WebP photos.
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
        const context = canvas.getContext('2d');
        for (let edge = Math.min(longest, maxEdge); edge >= 1; edge = Math.floor(edge * 0.75)) {
            canvas.width = Math.max(1, Math.round(image.naturalWidth * edge / longest));
            canvas.height = Math.max(1, Math.round(image.naturalHeight * edge / longest));
            context.imageSmoothingQuality = 'high';
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            for (const quality of [0.92, 0.8]) {
                const blob = await encode(canvas, type, quality);
                if (blob.size > 0 && blob.size <= limit) {
                    // Browsers without a WebP encoder return PNG from toBlob.
                    const extension = blob.type === 'image/jpeg' ? 'jpg' : blob.type.split('/')[1];
                    const name = file.name.replace(/\.[^.]+$/, '') + '.' + extension;
                    return new File([blob], name, { type: blob.type });
                }
                if (blob.type === 'image/png') break;
            }
        }
        throw new Error('Image is too large');
    } finally {
        URL.revokeObjectURL(url);
        canvas.width = canvas.height = 0;
    }
}

export function setupContestantPhoto(input) {
    const limit = Number(input.dataset.maxBytes);
    const status = document.getElementById('photo-status');
    const clear = document.getElementById('clear-photo');
    const actions = input.form.querySelector('fieldset.actions');
    let selection = 0;

    function report(message, state = 'ready') {
        status.textContent = message;
        status.style.color = state === 'error' ? 'var(--color-danger)' : 'var(--color-muted)';
        input.setCustomValidity(state === 'ready' ? '' : message);
        actions.disabled = state !== 'ready';
    }

    clear.addEventListener('click', () => {
        input.value = '';
        input.dispatchEvent(new Event('change'));
    });

    input.addEventListener('change', async () => {
        const current = ++selection;
        const file = input.files[0];
        clear.hidden = !file;
        if (!file) return report('');
        if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(file.type)) {
            return report('Choose a JPG, PNG, WebP or GIF image.', 'error');
        }
        if (file.size <= limit) return report('');
        if (file.type === 'image/gif') {
            return report('This GIF exceeds 2 MB. Select a smaller GIF or a still photo.', 'error');
        }

        report('Preparing your photo…', 'busy');
        try {
            const photo = await resizePhoto(file, limit);
            if (current !== selection) return;
            // Replace the file so a regular multipart submit never includes the original.
            const transfer = new DataTransfer();
            transfer.items.add(photo);
            input.files = transfer.files;
            if (input.files[0]?.size !== photo.size) throw new Error('File replacement failed');
            report('Photo ready for upload (' + Math.ceil(photo.size / 1024) + ' KB).');
        } catch {
            if (current === selection) {
                report('This photo could not be resized. Choose another photo or a JPG under 2 MB.', 'error');
            }
        }
    });

    input.form.addEventListener('submit', event => {
        if (input.files[0]?.size > limit) {
            event.preventDefault();
            report('Choose a smaller photo before submitting.', 'error');
        }
    });
}
