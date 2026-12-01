Place `fullchain.pem` and `privkey.pem` here (e.g. from Let's Encrypt / certbot). Never commit them.
For local testing generate a self-signed pair:

    openssl req -x509 -nodes -newkey rsa:2048 -days 30 -subj "/CN=localhost" \
      -keyout privkey.pem -out fullchain.pem
