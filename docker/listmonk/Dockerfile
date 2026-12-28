# syntax=docker/dockerfile:1
# Hikmah Online — listmonk (newsletter program) on Debian. The official image is Alpine, which this project does not
# use; this is the same official program, pinned with its checksum in versions.lock. Multi-arch: amd64 and arm64.
# Build context is the repository root.
FROM buildpack-deps:bookworm-curl AS download
COPY versions.lock /build/versions.lock
RUN set -eu; . /build/versions.lock; \
    arch="$(dpkg --print-architecture)"; \
    case "$arch" in \
        amd64) sum="$LISTMONK_SHA256_AMD64" ;; \
        arm64) sum="$LISTMONK_SHA256_ARM64" ;; \
        *) echo "listmonk: unsupported processor type $arch" >&2; exit 1 ;; \
    esac; \
    curl --fail --location --silent --show-error --retry 5 --output /build/listmonk.tar.gz \
        "https://github.com/knadh/listmonk/releases/download/v${LISTMONK_VERSION}/listmonk_${LISTMONK_VERSION}_linux_${arch}.tar.gz"; \
    echo "$sum  /build/listmonk.tar.gz" | sha256sum -c -; \
    mkdir -p /out/listmonk/uploads; \
    tar -xzf /build/listmonk.tar.gz -C /out/listmonk listmonk LICENSE

FROM debian:bookworm-slim
# Certificates for the TLS connection to the mail server.
COPY --from=download /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt
COPY --from=download --chown=65532:65532 /out/listmonk /listmonk
WORKDIR /listmonk
USER 65532:65532
EXPOSE 9000
# All settings come from LISTMONK_* variables (compose/compose.news.yml); there is no config file.
ENTRYPOINT ["/listmonk/listmonk", "--config", ""]
