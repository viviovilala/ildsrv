FROM python:3.11-slim
RUN apt-get update && apt-get install -y --no-install-recommends poppler-utils && rm -rf /var/lib/apt/lists/*
RUN pip install --no-cache-dir 'psycopg[binary]==3.2.3'
WORKDIR /bridge
COPY sync.py .
ENV PYTHONUNBUFFERED=1
CMD ["python", "sync.py"]
