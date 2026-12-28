# Dockerfile untuk API Node.js sederhana
FROM node:22-alpine
WORKDIR /app
COPY server.js .
EXPOSE 3000
CMD ["node", "server.js"]
# Bangun : docker build -t halo-node .
# Jalankan: docker run -d -p 3000:3000 --name halo halo-node
# Buka   : http://localhost:3000/halo
