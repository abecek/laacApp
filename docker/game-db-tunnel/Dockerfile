FROM alpine:3.22

ARG TUNNEL_UID=1000
ARG TUNNEL_GID=1000

RUN apk add --no-cache autossh openssh-client util-linux \
    && addgroup -S -g "${TUNNEL_GID}" laac-tunnel \
    && adduser -S -D -H -u "${TUNNEL_UID}" -G laac-tunnel laac-tunnel

COPY entrypoint.sh /usr/local/bin/laac-game-db-tunnel
COPY healthcheck.sh /usr/local/bin/laac-game-db-tunnel-healthcheck
COPY ssh-askpass.sh /usr/local/libexec/laac-ssh-askpass
COPY duration.sh /usr/local/libexec/laac-duration.sh

RUN chmod 0755 \
    /usr/local/bin/laac-game-db-tunnel \
    /usr/local/bin/laac-game-db-tunnel-healthcheck \
    /usr/local/libexec/laac-ssh-askpass

USER laac-tunnel:laac-tunnel

ENTRYPOINT ["/usr/local/bin/laac-game-db-tunnel"]
