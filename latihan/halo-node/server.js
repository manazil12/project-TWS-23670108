// server.js -- API "halo" paling sederhana dengan Node.js (tanpa library tambahan)
// Dipakai untuk latihan: membuat Dockerfile untuk bahasa selain PHP.
const http = require('http');

const server = http.createServer((req, res) => {
  res.setHeader('Content-Type', 'application/json');
  if (req.url === '/halo') {
    res.end(JSON.stringify({ pesan: 'Halo dari container Node.js', waktu: new Date().toISOString() }));
  } else {
    res.statusCode = 404;
    res.end(JSON.stringify({ pesan: 'Endpoint tidak ditemukan' }));
  }
});

// Di dalam container, dengarkan di 0.0.0.0 (semua alamat), bukan 127.0.0.1
server.listen(3000, '0.0.0.0', () => console.log('API Node berjalan di port 3000'));
