FROM python:3.13-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    TOR2BUILD_SOFFICE_PATH=/usr/bin/soffice

RUN apt-get update \
    && apt-get install --no-install-recommends -y fontconfig libreoffice-writer \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY requirements.lock ./requirements.lock
RUN python -m pip install --no-cache-dir -r requirements.lock
COPY app ./app
COPY assets ./assets

RUN useradd --create-home --uid 10001 worker \
    && install -d -o worker -g worker /home/worker/.cache/fontconfig
USER worker

EXPOSE 8101
ARG SOURCE_DIGEST=unrecorded
LABEL org.opencontainers.image.title="TOR2Build Document Worker" \
      org.opencontainers.image.revision="${SOURCE_DIGEST}"
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8101"]
