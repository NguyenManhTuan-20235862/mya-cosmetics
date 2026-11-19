FROM node:22.20.0-alpine AS deps
WORKDIR /app
COPY frontend/package*.json ./
RUN npm ci
FROM deps AS dev
COPY frontend/ ./
EXPOSE 3000
CMD ["npm", "run", "dev", "--", "--hostname", "0.0.0.0"]
FROM deps AS build
COPY frontend/ ./
ARG NEXT_PUBLIC_API_URL
ARG NEXT_PUBLIC_GOOGLE_LOGIN=0
ARG NEXT_PUBLIC_STORAGE_URL
ARG STORAGE_INTERNAL_URL
ENV NEXT_PUBLIC_API_URL=$NEXT_PUBLIC_API_URL NEXT_PUBLIC_STORAGE_URL=$NEXT_PUBLIC_STORAGE_URL STORAGE_INTERNAL_URL=$STORAGE_INTERNAL_URL NEXT_TELEMETRY_DISABLED=1
ENV NEXT_PUBLIC_GOOGLE_LOGIN=$NEXT_PUBLIC_GOOGLE_LOGIN
RUN npm run build && node tools/performance-report.mjs
FROM node:22.20.0-alpine AS prod
WORKDIR /app
ENV NODE_ENV=production HOSTNAME=0.0.0.0 PORT=3000 NEXT_TELEMETRY_DISABLED=1
COPY --from=build --chown=node:node /app/.next/standalone ./
COPY --from=build --chown=node:node /app/.next/static ./.next/static
COPY --from=build --chown=node:node /app/public ./public
USER node
EXPOSE 3000
CMD ["node", "server.js"]
