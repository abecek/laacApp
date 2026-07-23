FROM alpine:3.22

RUN apk add --no-cache ca-certificates curl openssl

COPY docker/tls/generate.sh /usr/local/bin/laac-tls

ENTRYPOINT ["/usr/local/bin/laac-tls"]
