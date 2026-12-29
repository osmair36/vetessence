// Conecta (mostrando o QR Code) e, opcionalmente, envia um teste: testar.bat 5544999999999
const fs = require('fs');
const path = require('path');
const { execFile } = require('child_process');
const api = require('./api');

const qrFile = path.join(__dirname, '..', 'qrcode.png');
const wait = ms => new Promise(r => setTimeout(r, ms));

(async () => {
    const number = (process.argv[2] || '').replace(/\D/g, '');
    let { code, data } = await api('POST', '/session/connect');
    if (code !== 202) throw new Error(data?.error || data?.reason || `HTTP ${code}`);

    let lastQr, opened = false;
    for (let i = 0; i < 100 && !data.connected; i++) {
        if (data.status === 'error') throw new Error('Falha na conexao. Veja logs/myzap.log');
        if (data.qrCode && data.qrCode !== lastQr) {
            lastQr = data.qrCode;
            fs.writeFileSync(qrFile, Buffer.from(lastQr.split(',').pop(), 'base64'));
            console.log('Leia o QR Code em qrcode.png com o WhatsApp do estabelecimento.');
            if (!opened && process.platform === 'win32') execFile('cmd', ['/c', 'start', '', qrFile]);
            opened = true;
        }
        await wait(3000);
        data = (await api('GET', '/session/status')).data;
    }
    fs.rmSync(qrFile, { force: true });
    if (!data.connected) throw new Error('Tempo esgotado sem conectar.');
    console.log('WhatsApp conectado.');

    if (number) {
        const r = await api('POST', '/sendText', { session: data.session, number, text: 'Teste do Amigo Bicho' });
        console.log('Envio:', r.code, JSON.stringify(r.data));
    }
})().catch(error => {
    console.error('Erro:', error.cause?.code === 'ECONNREFUSED' ? 'inicie antes com iniciar-myzap.bat' : error.message);
    process.exitCode = 1;
});
