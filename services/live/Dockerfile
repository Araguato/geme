FROM bluenviron/mediamtx:1 AS mtx

FROM nginx:1.27-alpine

RUN apk add --no-cache ca-certificates tzdata openssl

COPY --from=mtx /mediamtx /usr/local/bin/mediamtx
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8080 1935 8189/tcp 8189/udp

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
