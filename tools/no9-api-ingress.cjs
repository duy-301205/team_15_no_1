// Public HTTP entry point. The PHP upstream must be private.
const http = require('node:http');

const uploadHeader = 'x-no9-upload-check';
const maxBytes = 8 * 1024 * 1024;

async function readMultipart(request, headers) {
  const chunks = [];
  let size = 0;
  for await (const chunk of request) {
    size += chunk.length;
    if (size > maxBytes) {
      // Discard remaining bytes before forwarding the rejection to PHP.
      chunks.length = 0;
      continue;
    }
    chunks.push(chunk);
  }
  if (size > maxBytes) {
    headers[uploadHeader] = 'too-large';
    return Buffer.alloc(0);
  }

  let form;
  try {
    form = await new Response(Buffer.concat(chunks), {
      headers: { 'content-type': headers['content-type'] },
    }).formData();
  } catch {
    headers[uploadHeader] = 'invalid';
    return Buffer.alloc(0);
  }
  let files = 0;
  for (const value of form.values()) {
    if (value instanceof Blob) files++;
  }
  if (files > 1) {
    headers[uploadHeader] = 'multiple';
    return Buffer.alloc(0);
  }

  // Forward the parsed parts using one canonical encoding for PHP.
  const encoded = new Response(form);
  headers['content-type'] = encoded.headers.get('content-type');
  headers[uploadHeader] = 'checked';
  return Buffer.from(await encoded.arrayBuffer());
}

function createIngress(phpPort) {
  return http.createServer(async (request, response) => {
    try {
      const headers = { ...request.headers };
      delete headers[uploadHeader];
      delete headers.connection;
      const pathname = new URL(request.url, 'http://localhost').pathname;
      let body;
      if (request.method === 'POST' && pathname === '/app/controller/device.php'
          && /^multipart\/form-data\b/i.test(headers['content-type'] || '')) {
        body = await readMultipart(request, headers);
        headers['content-length'] = String(body.length);
        delete headers['transfer-encoding'];
      }

      const upstream = http.request({
        hostname: '127.0.0.1', port: phpPort, path: request.url,
        method: request.method, headers,
      }, incoming => {
        response.writeHead(incoming.statusCode, incoming.headers);
        incoming.on('error', () => response.destroy());
        incoming.pipe(response);
      });
      upstream.on('error', () => {
        if (!response.headersSent) response.writeHead(502);
        response.end();
      });
      response.on('close', () => upstream.destroy());
      if (body !== undefined) upstream.end(body);
      else request.pipe(upstream);
    } catch {
      response.writeHead(400);
      response.end();
    }
  });
}

module.exports = { createIngress };
if (require.main === module) {
  const [port = '8000', phpPort = '8001'] = process.argv.slice(2);
  createIngress(Number(phpPort)).listen(Number(port), '127.0.0.1', () => {
    console.log('API: http://127.0.0.1:' + port);
  });
}
