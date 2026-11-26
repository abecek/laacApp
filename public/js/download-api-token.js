const tokenCopy = document.querySelector('[data-api-token-copy]');
const tokenInput = tokenCopy?.querySelector('[data-api-token-value]');
const copyTokenButton = tokenCopy?.querySelector('[data-api-token-copy-button]');
const copyTokenStatus = tokenCopy?.querySelector('[data-api-token-copy-status]');

if (tokenInput && copyTokenButton && copyTokenStatus) {
    copyTokenButton.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(tokenInput.value);
            copyTokenStatus.textContent = 'Token copied.';
        } catch {
            tokenInput.focus();
            tokenInput.select();
            copyTokenStatus.textContent = 'Automatic copy failed. Copy the selected token.';
        }
    });
}
