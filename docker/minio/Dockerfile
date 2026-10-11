# Official prebuilt MinIO images are no longer publicly pullable.
# Build the pinned upstream release using the Go module proxy.
FROM golang:1.24.2-alpine AS build
RUN go install github.com/minio/minio@RELEASE.2025-04-22T22-12-26Z
FROM alpine:3.22.2
RUN apk add --no-cache ca-certificates
COPY --from=build /go/bin/minio /usr/local/bin/minio
EXPOSE 9000 9001
ENTRYPOINT ["minio"]
