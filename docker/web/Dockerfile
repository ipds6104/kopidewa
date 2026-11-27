FROM node:20-alpine AS frontend-builder

WORKDIR /app

COPY apps/frontend/package.json ./
RUN npm install --legacy-peer-deps

COPY apps/frontend/ ./

ARG VITE_API_BASE_URL=/api
ARG VITE_ASSET_BASE_URL=
ARG VITE_APP_NAME="KOPI DEWA"
ARG VITE_APP_SUBTITLE="Kolaborasi Pengendalian Inflasi Daerah Kabupaten Mempawah"
ARG VITE_REGION_ID="mempawah"
ARG VITE_REGION_NAME="Kabupaten Mempawah"
ARG VITE_REGION_DISTRICT="Mempawah Hilir"
ARG VITE_REGION_LAT="0.36"
ARG VITE_REGION_LNG="108.96"
ARG VITE_INSTITUTION_NAME="Dinas Perdagangan, Perindustrian dan Tenaga Kerja Kabupaten Mempawah"
ARG VITE_INSTITUTION_ADDRESS="Jalan Raden Kusno, Kelurahan Tengah, Kecamatan Mempawah Hilir"
ARG VITE_INSTITUTION_CITY_ZIP="Kabupaten Mempawah, Kalimantan Barat 78912"
ARG VITE_INSTITUTION_PHONE="(0561) 691037"
ARG VITE_INSTITUTION_EMAIL="perindagnakerdinas@gmail.com"
ARG VITE_COPYRIGHT_YEAR="2026"
ARG VITE_LOGO_MAIN="MPW.png"
ARG VITE_LOGO_PARTNER="BPS.png"

ENV VITE_API_BASE_URL=$VITE_API_BASE_URL \
    VITE_ASSET_BASE_URL=$VITE_ASSET_BASE_URL \
    VITE_APP_NAME=$VITE_APP_NAME \
    VITE_APP_SUBTITLE=$VITE_APP_SUBTITLE \
    VITE_REGION_ID=$VITE_REGION_ID \
    VITE_REGION_NAME=$VITE_REGION_NAME \
    VITE_REGION_DISTRICT=$VITE_REGION_DISTRICT \
    VITE_REGION_LAT=$VITE_REGION_LAT \
    VITE_REGION_LNG=$VITE_REGION_LNG \
    VITE_INSTITUTION_NAME=$VITE_INSTITUTION_NAME \
    VITE_INSTITUTION_ADDRESS=$VITE_INSTITUTION_ADDRESS \
    VITE_INSTITUTION_CITY_ZIP=$VITE_INSTITUTION_CITY_ZIP \
    VITE_INSTITUTION_PHONE=$VITE_INSTITUTION_PHONE \
    VITE_INSTITUTION_EMAIL=$VITE_INSTITUTION_EMAIL \
    VITE_COPYRIGHT_YEAR=$VITE_COPYRIGHT_YEAR \
    VITE_LOGO_MAIN=$VITE_LOGO_MAIN \
    VITE_LOGO_PARTNER=$VITE_LOGO_PARTNER

RUN SKIP_LINT=true npx quasar build

FROM nginx:1.27-alpine

COPY docker/web/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend-builder /app/dist/spa /usr/share/nginx/html
COPY apps/backend/public/komoditas /usr/share/nginx/html/komoditas

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD wget -qO- http://127.0.0.1/up || exit 1
