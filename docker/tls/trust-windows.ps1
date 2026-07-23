param(
    [Parameter(Mandatory = $true)]
    [string] $CertificatePath,

    [ValidateSet('Ensure', 'Status')]
    [string] $Mode = 'Ensure'
)

$certificate = [System.Security.Cryptography.X509Certificates.X509Certificate2]::new($CertificatePath)
$existingCertificate = Get-ChildItem Cert:\CurrentUser\Root |
    Where-Object { $_.Thumbprint -eq $certificate.Thumbprint } |
    Select-Object -First 1

if ($Mode -eq 'Status') {
    if ($null -ne $existingCertificate) {
        Write-Output 'LAAC local CA is trusted by the current Windows user.'
        exit 0
    }

    Write-Error 'LAAC local CA is not trusted by the current Windows user.'
    exit 1
}

if ($null -ne $existingCertificate) {
    Write-Output 'LAAC local CA is already trusted by the current Windows user.'
    exit 0
}

$null = Import-Certificate -FilePath $CertificatePath -CertStoreLocation Cert:\CurrentUser\Root
Write-Output 'Trusted the LAAC local CA for the current Windows user.'
