# Nessuna dipendenza da installare: relay_proxy.py usa solo la libreria
# standard di Python. L'immagine ufficiale slim basta cosi' com'e'.
FROM python:3.12-slim
WORKDIR /app
COPY relay_proxy.py .
EXPOSE 8080
CMD ["python", "relay_proxy.py"]
