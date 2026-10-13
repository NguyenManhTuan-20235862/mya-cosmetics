FROM redis:7.4.6-alpine
COPY docker/redis/start.sh /usr/local/bin/start-secure-redis
RUN chmod 755 /usr/local/bin/start-secure-redis
CMD ["start-secure-redis"]
