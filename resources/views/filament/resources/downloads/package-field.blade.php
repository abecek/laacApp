<div class="relative grid self-start gap-2">
    <label id="{{ $packageFieldId }}-label" for="{{ $packageFieldId }}" class="text-sm font-medium">Package</label>
    <input id="{{ $packageFieldId }}" type="file" required class="peer sr-only"
        aria-labelledby="{{ $packageFieldId }}-label" aria-describedby="{{ $packageFieldId }}-help"
        accept=".exe,.msi,.bin,.appimage,.dmg,.pkg,.zip,.rar,.tar,.tgz,.gz,.bz2,.xz" />
    <label for="{{ $packageFieldId }}" data-download-dropzone
        class="block cursor-pointer rounded-lg border border-dashed border-gray-300 p-4 text-center text-sm
            peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500
            dark:border-gray-600">
        <span id="{{ $packageFieldId }}-help">
            Drop a package here or <span class="font-medium underline">browse files</span>.
        </span>
    </label>
    <p data-download-package-name aria-live="polite" class="break-all text-sm" hidden></p>
</div>
