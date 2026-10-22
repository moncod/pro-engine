FROM node:24.11.0-alpine3.22 AS web-assets
WORKDIR /app
COPY web/package.json web/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit
COPY web/ ./
RUN npm run build

FROM nginx:1.28.0-alpine
COPY deploy/nginx.conf /etc/nginx/conf.d/default.conf
COPY backend/public /var/www/backend/public
COPY --from=web-assets /app/dist /var/www/backend/public/build
RUN chmod -R a=rX /var/www/backend/public
EXPOSE 8080
