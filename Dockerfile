# syntax=docker/dockerfile:1
# heimdall-gusgato: this fork's code laid over the pinned LinuxServer image.
#
# The LSIO image keeps Heimdall's code in the image (/app/www-tmp, moved to /app/www on a
# new container's first start) and only data in /config (sqlite, .env, icons, SupportedApps).
# So swapping /app/www-tmp for this tree is all the packaging needs. See PLAN.md §2d.
#
# Bump BASE deliberately (never :latest) when merging a new upstream tag; record it in VERSION's PR.
ARG BASE=lscr.io/linuxserver/heimdall:v2.8.5-ls376
FROM ${BASE}

ARG VERSION=dev
ARG REVISION=unknown
LABEL org.opencontainers.image.title="heimdall-gusgato" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.revision="${REVISION}" \
      org.opencontainers.image.source="https://github.com/thattomjohnson/heimdall" \
      org.opencontainers.image.base.name="lscr.io/linuxserver/heimdall:v2.8.5-ls376" \
      gusgato.upstream.heimdall="v2.8.5"

# Replace the upstream release tarball with this fork's tree (filtered by .dockerignore).
# This runs inside the image build only; nothing on a host is touched.
RUN rm -rf /app/www-tmp
COPY . /app/www-tmp/

# Extra s6 service: Laravel scheduler (stock image only runs the queue worker).
# docker-gusgato/ has to stay in the build context for this COPY, so drop its copy
# from the app tree afterwards.
COPY docker-gusgato/root/ /
RUN rm -rf /app/www-tmp/docker-gusgato \
 && chmod +x /etc/s6-overlay/s6-rc.d/svc-scheduler/run /etc/s6-overlay/s6-rc.d/init-gusgato-migrate/run \
 && printf '%s\n' "${VERSION}" > /app/gusgato_version
