if (!window.laacDownloadUploadRegistered) {
    window.laacDownloadUploadRegistered = true;

    const uploads = new WeakMap();
    const fieldLabels = {
        key: 'Resource key',
        resource_name: 'Name',
        description: 'Description',
        version: 'Version',
        notes: 'Release notes',
        name: 'Package',
        size: 'Package',
        chunk: 'Package',
    };
    const failureMessages = {
        401: 'Sign in to the admin panel again before retrying the upload.',
        403: 'Your account does not have permission to upload this package.',
        404: 'The upload session or draft is no longer available. Open Manage releases to check the draft.',
        409: 'The release or upload status changed. Open Manage releases to check the draft.',
        413: 'The server rejected the upload because the request is too large.',
        419: 'Your session expired. Reload the page and sign in again if prompted.',
        422: 'The server rejected the upload. Check the package and try again.',
        429: 'Too many requests. Wait a moment and try again.',
    };

    function showErrors(container, messages) {
        container.replaceChildren(...messages.map((message) => {
            const item = document.createElement('li');
            item.textContent = message;
            return item;
        }));
    }

    function packageError(input, limit) {
        const file = input.files[0];
        if (!file || file.size < 1) return 'Package: choose a non-empty file.';
        if (file.size > limit) return 'Package: the file exceeds the configured upload limit.';
        const name = file.name.toLowerCase();
        if (!input.accept.split(',').some(extension => name.endsWith(extension))) {
            return 'Package: choose a supported executable or archive.';
        }
        return null;
    }

    function updatePackageSelection(form, input, message = null) {
        const file = input.files[0];
        const fileName = form.querySelector('[data-download-package-name]');
        const status = form.querySelector('[role="status"]');
        const errors = form.querySelector('[data-upload-errors]');
        const error = message ?? (file ? packageError(input, Number(form.dataset.limit)) : null);

        fileName.textContent = file ? file.name : '';
        fileName.hidden = !file;
        status.textContent = '';
        input.setAttribute('aria-invalid', error ? 'true' : 'false');
        showErrors(errors, error ? [error] : []);
    }

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;
        const form = input.closest('[data-download-upload]');
        if (form) updatePackageSelection(form, input);
    });

    const dropHighlight = ['bg-gray-100', 'dark:bg-gray-900'];
    document.addEventListener('dragover', (event) => {
        const zone = event.target.closest?.('[data-download-dropzone]');
        if (!zone || !event.dataTransfer?.types.includes('Files')) return;
        event.preventDefault();
        const input = zone.closest('[data-download-upload]').querySelector('input[type="file"]');
        event.dataTransfer.dropEffect = input.disabled ? 'none' : 'copy';
        if (!input.disabled) zone.classList.add(...dropHighlight);
    });

    document.addEventListener('dragleave', (event) => {
        const zone = event.target.closest?.('[data-download-dropzone]');
        if (zone && !zone.contains(event.relatedTarget)) zone.classList.remove(...dropHighlight);
    });

    document.addEventListener('drop', (event) => {
        const zone = event.target.closest?.('[data-download-dropzone]');
        const files = event.dataTransfer?.files;
        if (!zone || !files?.length) return;
        event.preventDefault();
        zone.classList.remove(...dropHighlight);
        const form = zone.closest('[data-download-upload]');
        const input = form.querySelector('input[type="file"]');
        if (input.disabled) return;

        if (files.length !== 1) {
            input.value = '';
            updatePackageSelection(form, input, 'Package: drop one file per release.');
            return;
        }
        input.files = files;
        updatePackageSelection(form, input);
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-download-upload]')) return;
        event.preventDefault();

        const input = form.querySelector('input[type="file"]');
        const button = form.querySelector('button[type="submit"]');
        const progress = form.querySelector('progress');
        const status = form.querySelector('[role="status"]');
        const errors = form.querySelector('[data-upload-errors]');
        const file = input.files[0];
        errors.replaceChildren();
        const error = packageError(input, Number(form.dataset.limit));
        if (error) {
            input.setAttribute('aria-invalid', 'true');
            showErrors(errors, [error]);
            return;
        }

        const headers = {
            Accept: 'application/json',
            'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
        };
        async function post(url, body, retry = false) {
            for (let attempt = 0; ; attempt++) {
                let response;
                try {
                    response = await fetch(url, {method: 'POST', headers, body});
                } catch {
                    if (!retry || attempt >= 2) {
                        throw new Error('The connection was interrupted. Check your connection and try again.');
                    }
                    continue;
                }
                if (response.ok) {
                    if (response.status === 204) return null;
                    if (response.redirected) throw new Error(failureMessages[401]);
                    return response.json().catch(() => {
                        throw new Error('The server returned an unexpected response. Reload the page and try again.');
                    });
                }
                if (retry && response.status >= 500 && attempt < 2) continue;
                const error = new Error(failureMessages[response.status] ?? 'The server could not complete the upload. Try again.');
                if (response.status === 422) {
                    const result = await response.json().catch(() => ({}));
                    error.validationMessages = Object.entries(result.errors ?? {}).flatMap(([field, messages]) =>
                        messages.map((message) => fieldLabels[field] ? `${fieldLabels[field]}: ${message}` : message),
                    );
                }
                throw error;
            }
        }

        button.disabled = true;
        input.disabled = true;
        progress.classList.remove('hidden');
        status.textContent = 'Uploading package…';
        try {
            let upload = uploads.get(form);
            if (!upload || upload.file !== file) {
                const details = new FormData(form);
                details.set('name', file.name);
                details.set('size', file.size);
                upload = {file, offset: 0, ...await post(form.action, details)};
                uploads.set(form, upload);
            }
            while (upload.offset < file.size) {
                const chunk = new FormData();
                chunk.append('offset', upload.offset);
                chunk.append('chunk', file.slice(upload.offset, upload.offset + upload.chunk_bytes), 'chunk');
                const result = await post(form.dataset.append.replace('UPLOAD_ID', upload.id), chunk, true);
                if (result.offset <= upload.offset || result.offset > file.size) {
                    throw new Error('Unexpected upload offset.');
                }
                upload.offset = result.offset;
                progress.value = 100 * upload.offset / file.size;
            }
            status.textContent = 'Verifying package…';
            await post(form.dataset.finish.replace('UPLOAD_ID', upload.id), undefined, true);
            window.location.assign(upload.redirect_url || form.dataset.returnUrl);
        } catch (error) {
            status.textContent = '';
            progress.classList.add('hidden');
            showErrors(errors, error.validationMessages?.length ? error.validationMessages : [error.message]);
            button.disabled = false;
            input.disabled = false;
        }
    });
}
