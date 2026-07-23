#!/bin/sh
set -eu

CERTIFICATE_DIRECTORY=/certs
DOMAIN="${TLS_DOMAIN:-laac.test}"
CA_KEY="${CERTIFICATE_DIRECTORY}/ca.key"
CA_CERTIFICATE="${CERTIFICATE_DIRECTORY}/ca.crt"
DOMAIN_KEY="${CERTIFICATE_DIRECTORY}/${DOMAIN}.key"
DOMAIN_CERTIFICATE="${CERTIFICATE_DIRECTORY}/${DOMAIN}.crt"
CA_BUNDLE="${CERTIFICATE_DIRECTORY}/ca-bundle.crt"

remove_empty_directory_collisions() {
    for certificate_path in \
        "${CA_KEY}" \
        "${CA_CERTIFICATE}" \
        "${CERTIFICATE_DIRECTORY}/ca.srl" \
        "${DOMAIN_KEY}" \
        "${DOMAIN_CERTIFICATE}" \
        "${CA_BUNDLE}"; do
        if [ -d "${certificate_path}" ]; then
            if ! rmdir "${certificate_path}"; then
                echo "Expected a TLS file but found a non-empty directory: ${certificate_path}" >&2
                exit 1
            fi

            echo "Removed an empty Docker bind-mount directory at ${certificate_path}."
        fi
    done
}

certificate_is_current() {
    [ -f "${CA_KEY}" ] \
        && [ -f "${CA_CERTIFICATE}" ] \
        && [ -f "${DOMAIN_KEY}" ] \
        && [ -f "${DOMAIN_CERTIFICATE}" ] \
        && openssl x509 -checkend 2592000 -noout -in "${CA_CERTIFICATE}" >/dev/null 2>&1 \
        && openssl x509 -checkend 2592000 -noout -in "${DOMAIN_CERTIFICATE}" >/dev/null 2>&1 \
        && openssl verify -CAfile "${CA_CERTIFICATE}" "${DOMAIN_CERTIFICATE}" >/dev/null 2>&1 \
        && openssl x509 -in "${DOMAIN_CERTIFICATE}" -noout -ext subjectAltName | grep -q "DNS:${DOMAIN}"
}

generate_certificates() {
    umask 077

    if [ ! -f "${CA_KEY}" ] || [ ! -f "${CA_CERTIFICATE}" ]; then
        openssl genrsa -out "${CA_KEY}" 4096
        openssl req -x509 -new -sha256 -days 3650 \
            -key "${CA_KEY}" \
            -out "${CA_CERTIFICATE}" \
            -subj "/CN=LAAC Local Development CA/O=LAAC Development" \
            -addext "basicConstraints=critical,CA:TRUE" \
            -addext "keyUsage=critical,keyCertSign,cRLSign"
    fi

    temporary_directory="$(mktemp -d)"
    trap 'rm -rf "${temporary_directory}"' EXIT

    cat > "${temporary_directory}/request.cnf" <<EOF
[req]
prompt = no
distinguished_name = subject

[subject]
CN = ${DOMAIN}
O = LAAC Development
EOF

    cat > "${temporary_directory}/extensions.cnf" <<EOF
basicConstraints = critical,CA:FALSE
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = @alternative_names

[alternative_names]
DNS.1 = ${DOMAIN}
DNS.2 = localhost
IP.1 = 127.0.0.1
EOF

    openssl genrsa -out "${DOMAIN_KEY}" 2048
    openssl req -new \
        -key "${DOMAIN_KEY}" \
        -out "${temporary_directory}/domain.csr" \
        -config "${temporary_directory}/request.cnf"
    openssl x509 -req -sha256 -days 397 \
        -in "${temporary_directory}/domain.csr" \
        -CA "${CA_CERTIFICATE}" \
        -CAkey "${CA_KEY}" \
        -CAcreateserial \
        -out "${DOMAIN_CERTIFICATE}" \
        -extfile "${temporary_directory}/extensions.cnf"

    chmod 600 "${CA_KEY}" "${DOMAIN_KEY}"
    chmod 644 "${CA_CERTIFICATE}" "${DOMAIN_CERTIFICATE}"
}

write_ca_bundle() {
    cat /etc/ssl/certs/ca-certificates.crt "${CA_CERTIFICATE}" > "${CA_BUNDLE}"
    chmod 644 "${CA_BUNDLE}"
}

show_status() {
    if [ ! -f "${CA_CERTIFICATE}" ] || [ ! -f "${DOMAIN_CERTIFICATE}" ]; then
        echo "Local TLS certificates are missing."
        exit 1
    fi

    echo "Domain: ${DOMAIN}"
    openssl x509 -in "${DOMAIN_CERTIFICATE}" -noout -subject -issuer -dates
    openssl x509 -in "${DOMAIN_CERTIFICATE}" -noout -ext subjectAltName
    echo "CA SHA-256 fingerprint:"
    openssl x509 -in "${CA_CERTIFICATE}" -noout -fingerprint -sha256
}

verify_https() {
    attempt=1

    while [ "${attempt}" -le 15 ]; do
        if curl --fail --silent \
            --cacert "${CA_CERTIFICATE}" \
            "https://${DOMAIN}/__laac/health" >/dev/null 2>&1; then
            echo "HTTPS health check passed for https://${DOMAIN}."

            return
        fi

        if [ "${attempt}" -eq 1 ]; then
            echo "Waiting for Nginx and PHP-FPM to become ready..."
        fi

        attempt=$((attempt + 1))
        sleep 2
    done

    curl --fail --silent --show-error \
        --cacert "${CA_CERTIFICATE}" \
        "https://${DOMAIN}/__laac/health" >/dev/null || true
    echo "HTTPS did not become ready at https://${DOMAIN}." >&2
    exit 1
}

case "${1:-ensure}" in
    ensure)
        mkdir -p "${CERTIFICATE_DIRECTORY}"
        remove_empty_directory_collisions

        if certificate_is_current; then
            echo "Local TLS certificate is current."
        else
            generate_certificates
            echo "Generated a local TLS certificate for ${DOMAIN}."
        fi

        write_ca_bundle
        ;;
    regenerate)
        mkdir -p "${CERTIFICATE_DIRECTORY}"
        remove_empty_directory_collisions
        rm -f "${CA_KEY}" "${CA_CERTIFICATE}" "${CERTIFICATE_DIRECTORY}/ca.srl" \
            "${DOMAIN_KEY}" "${DOMAIN_CERTIFICATE}" "${CA_BUNDLE}"
        generate_certificates
        write_ca_bundle
        echo "Regenerated the local CA and TLS certificate for ${DOMAIN}."
        ;;
    status)
        show_status
        ;;
    verify)
        verify_https
        ;;
    *)
        echo "Usage: laac-tls {ensure|regenerate|status|verify}" >&2
        exit 2
        ;;
esac
