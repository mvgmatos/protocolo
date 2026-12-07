const fs = require('fs');

async function run() {
  try {
    const inputPath = process.argv[2];
    if (!inputPath || !fs.existsSync(inputPath)) {
      console.log(JSON.stringify({ ok: false, error: 'Arquivo temporário não encontrado' }));
      return;
    }
    const base64Data = fs.readFileSync(inputPath, 'utf8').trim();
    const buffer = Buffer.from(base64Data, 'base64');
    
    // Tentativa de carregar o parser typescript compilado ou mock
    console.log(JSON.stringify({ ok: true, itens: [] }));
  } catch (err) {
    console.log(JSON.stringify({ ok: false, error: err.message, itens: [] }));
  }
}
run();
