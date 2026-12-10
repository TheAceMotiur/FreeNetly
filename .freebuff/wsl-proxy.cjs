const http = require('http');
const net = require('net');

const PORT = Number(process.env.PROXY_PORT || 8899);
const HOST = process.env.PROXY_HOST || '172.24.64.1';

const server = http.createServer((req, res) => {
  let target;
  try {
    target = new URL(req.url);
  } catch {
    res.writeHead(400);
    res.end('bad request');
    return;
  }

  const upstream = http.request(
    {
      host: target.hostname,
      port: target.port || 80,
      path: target.pathname + target.search,
      method: req.method,
      headers: req.headers,
    },
    (answer) => {
      res.writeHead(answer.statusCode || 502, answer.headers);
      answer.pipe(res);
    },
  );

  upstream.on('error', () => {
    res.writeHead(502);
    res.end('upstream error');
  });

  req.pipe(upstream);
});

server.on('connect', (req, client, head) => {
  const [host, port] = req.url.split(':');
  const upstream = net.connect(Number(port) || 443, host, () => {
    client.write('HTTP/1.1 200 Connection Established\r\n\r\n');
    if (head && head.length) {
      upstream.write(head);
    }
    upstream.pipe(client);
    client.pipe(upstream);
  });

  upstream.on('error', () => client.destroy());
  client.on('error', () => upstream.destroy());
});

server.listen(PORT, HOST, () => {
  console.log(`proxy on ${HOST}:${PORT}`);
});
