FROM node:24.11.0-alpine3.22 AS build
WORKDIR /app
COPY package.json package-lock.json tsconfig.json ./
RUN npm ci
COPY src ./src
RUN npm run build && npm prune --omit=dev

FROM node:24.11.0-alpine3.22
ENV NODE_ENV=production PORT=8201 BUILD_WORKER_STATE_PATH=/data/runs.json
RUN apk add --no-cache docker-cli
WORKDIR /app
COPY --from=build /app/package.json /app/package-lock.json ./
COPY --from=build /app/node_modules ./node_modules
COPY --from=build /app/dist ./dist
RUN addgroup -g 10001 worker && adduser -D -u 10001 -G worker worker && install -d -o worker -g worker /data
USER worker
EXPOSE 8201
ARG SOURCE_DIGEST=unrecorded
LABEL org.opencontainers.image.title="TOR2Build Build Worker" \
      org.opencontainers.image.revision="${SOURCE_DIGEST}"
CMD ["node", "dist/src/server.js"]
