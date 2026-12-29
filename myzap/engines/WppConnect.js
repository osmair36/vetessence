/*
 * @Author: Eduardo Policarpo
 * @contact: +55 43996611437
 * @Date: 2021-05-10 18:09:49
 * @LastEditTime: 2021-06-07 03:18:01
 */
const wppconnect = require('@wppconnect-team/wppconnect');
const Sessions = require('../controllers/sessions');
const events = require('../controllers/events');
const webhooks = require('../controllers/webhooks');
const config = require('../config');
const { findBrowser } = require('../lib/browser');

// Configurações de reconexão
const MAX_RECONNECTION_ATTEMPTS = 5;
const RECONNECTION_DELAY = 5000; // 5 segundos
const HEALTH_CHECK_INTERVAL = 300000; // 5 minutos

module.exports = class Wppconnect {

    static async start(req, res, session) {

        let token;
        try {
            token = await this.getToken(session);
        } catch (e) {
            console.error('[ENGINE ERROR] Falha ao obter token:', e);
            token = {}; // Assume sessão nova em caso de erro de leitura
        }

        if (token === 'no results found' || !token) {
            token = {};
        }

        console.log('Starting WPPConnect create for session:', session);

        try {
            const fs = require('fs');
            const path = require('path');
            const sessionDir = path.join(__dirname, '..', 'tokens', session);
            if (!fs.existsSync(sessionDir)) {
                fs.mkdirSync(sessionDir, { recursive: true });
            }

            const browserExecutable = findBrowser();
            const puppeteerOptions = {
                userDataDir: sessionDir
            };
            if (browserExecutable) {
                puppeteerOptions.executablePath = browserExecutable;
            }

            const client = await wppconnect.create({
                session: session,
                puppeteerOptions,
                tokenStore: 'memory',
                catchQR: (base64Qrimg) => {
                    Sessions.addInfoSession(session, {
                        qrCode: base64Qrimg,
                        qrGeneratedAt: Date.now(),
                        status: 'qrcode'
                    });
                },
                statusFind: (statusSession, sessionName) => {
                    console.log(`[STATUS] Sessao ${sessionName}: ${statusSession}`);
                    const patch = { status: statusSession };
                    if (['isLogged', 'qrReadSuccess', 'chatsAvailable', 'inChat'].includes(statusSession)) {
                        patch.qrCode = null;
                        patch.qrGeneratedAt = null;
                        patch.failed = false;
                    }
                    Sessions.addInfoSession(sessionName, patch);
                    if (statusSession !== 'qrReadSuccess') {
                        webhooks.wh_connect(sessionName, statusSession);
                    }
                    if (statusSession === 'browserClose' ||
                        statusSession === 'qrReadFail' ||
                        statusSession === 'autocloseCalled' ||
                        statusSession === 'serverClose') {
                        req.io.emit('whatsapp-status', false);
                    }
                    if (statusSession === 'isLogged' ||
                        statusSession === 'qrReadSuccess' ||
                        statusSession === 'chatsAvailable' ||
                        statusSession === 'inChat') {
                        req.io.emit('whatsapp-status', true);
                    }
                },
                headless: true,
                logQR: false, // nunca gravar QR de autenticacao nos logs
                browserWS: '',
                useChrome: !browserExecutable,
                updatesLog: false,
                autoClose: 0,
                browserArgs: [
                    '--no-sandbox',
                    '--disable-setuid-sandbox',
                    '--disable-dev-shm-usage',
                    '--disable-accelerated-2d-canvas',
                    '--no-first-run',
                    '--disable-gpu',
                    '--disable-extensions'
                ],

                createPathFileToken: false,
                sessionToken: {
                    WABrowserId: token && token.WABrowserId ? token.WABrowserId : undefined,
                    WASecretBundle: token && token.WASecretBundle ? token.WASecretBundle : undefined,
                    WAToken1: token && token.WAToken1 ? token.WAToken1 : undefined,
                    WAToken2: token && token.WAToken2 ? token.WAToken2 : undefined
                }
            });

            wppconnect.defaultLogger.level = process.env.LOG_LEVEL || 'info';
            let info = null;
            try { info = await client.getHostDevice(); } catch { info = null; }
            const phone = (info && (info.id?.user || info.wid?.user)) ? (info.id?.user || info.wid?.user) : null;
            const pushname = (info && (info.pushname || info.verifiedName)) ? (info.pushname || info.verifiedName) : null;
            webhooks.wh_connect(session, 'connected');
            events.receiveMessage(session, client);
            events.statusMessage(session, client);
            if (config.useHere === 'true') {
                events.statusConnection(session, client);
            }

            // Adicionar monitoramento de estado para reconexão automática
            this.setupConnectionMonitoring(session, client);

            // Health check para detectar e recuperar sessões mortas
            this.startHealthCheck(session, client);

            Sessions.addInfoSession(session, {
                client: client,
                phone: phone,
                pushname: pushname,
                qrCode: null,
                qrGeneratedAt: null,
                reconnectionAttempts: 0,
                failed: false,
                req: req,
                res: res
            });
            return client;
        } catch (error) {
            console.error('[ENGINE ERROR] Falha ao iniciar WPPConnect:', error?.message || 'erro desconhecido');
            Sessions.addInfoSession(session, { failed: true, qrCode: null, qrGeneratedAt: null });
            return null;
        }

    }

    static async stop(session) {
        let data = Sessions.getSession(session)

        // Limpar health check interval se existir
        if (data && data.healthCheckInterval) {
            clearInterval(data.healthCheckInterval);
            console.log(`[HEALTH CHECK] Health check interrompido para sessão: ${session}`);
        }

        if (data && data.client) {
            let response = await data.client.close()
            if (response) {
                console.log(`✅ Sessão ${session} fechada com sucesso`);
                return true
            }
        }
        return false
    }
    static async exportQR(req, res, qrCode, session) {
        qrCode = qrCode.replace('data:image/png;base64,', '');
        const imageBuffer = Buffer.from(qrCode, 'base64');
        req.io.emit('qrCode',
            {
                data: 'data:image/png;base64,' + imageBuffer.toString('base64'),
                session: session
            }
        );
    }

    // Sem banco em nuvem: o login fica salvo no perfil do navegador (tokens/<sessao>)
    static async getToken() {
        return {};
    }

    // Configurar monitoramento de conexão para reconexão automática
    static setupConnectionMonitoring(session, client) {
        console.log(`[RECONNECTION] Configurando monitoramento de conexão para sessão: ${session}`);

        client.onStateChange(async (state) => {
            console.log(`[STATE CHANGE] Sessão ${session}: ${state}`);

            // ✅ FIX 3: Resetar contador de reconexão ao conectar com sucesso
            if (state === 'CONNECTED') {
                const currentData = Sessions.getSession(session);
                if (currentData && (currentData.reconnectionAttempts || 0) > 0) {
                    Sessions.addInfoSession(session, { reconnectionAttempts: 0 });
                    console.log(`✅ [RECONNECTION] Sessão ${session} conectada. Contador de reconexão resetado.`);
                }
                return;
            }

            // Estados que indicam desconexão real
            const disconnectedStates = ['CONFLICT', 'UNPAIRED', 'UNLAUNCHED', 'TIMEOUT', 'DEPRECATED_VERSION'];

            if (disconnectedStates.includes(state)) {
                console.warn(`⚠️ Desconexão detectada para sessão ${session}: ${state}`);

                // Force whatsapp take over em caso de CONFLICT
                if (state === 'CONFLICT') {
                    try {
                        await client.useHere();
                        console.log(`✅ useHere() chamado com sucesso para sessão ${session}`);
                        return; // useHere() resolve o CONFLICT sem precisar reconectar
                    } catch (error) {
                        console.error(`❌ Erro ao chamar useHere():`, error);
                    }
                }

                // Notificar webhooks sobre desconexão
                if (state === 'UNPAIRED') {
                    webhooks.wh_connect(session, 'disconnectedMobile');
                }

                // Tentar reconexão automática
                await this.attemptReconnection(session);
            }
        });
    }

    // Tentar reconexão automática com backoff exponencial
    // ✅ FIX 1 + FIX 2: Salva req/res/metadata ANTES de deletar a sessão e restaura após reconexão
    static async attemptReconnection(session) {
        const sessionData = Sessions.getSession(session);

        if (!sessionData) {
            console.error(`❌ Sessão ${session} não encontrada para reconexão`);
            return;
        }

        const attempts = sessionData.reconnectionAttempts || 0;

        if (attempts >= MAX_RECONNECTION_ATTEMPTS) {
            console.error(`❌ Máximo de tentativas de reconexão atingido para sessão ${session}`);
            console.error(`   Por favor, reconecte manualmente escaneando o QR Code em: https://${config.host}:${config.port}/start`);
            return;
        }

        // ✅ FIX 1: Salvar req, res e todos os metadados ANTES de qualquer operação de exclusão
        // (antes eram recuperados DEPOIS da exclusão, retornando undefined)
        const savedReq = sessionData.req;
        const savedRes = sessionData.res;

        // ✅ FIX 2: Salvar todos os metadados de autenticação e webhooks antes de deletar
        const savedMetadata = {
            apitoken:   sessionData.apitoken,
            sessionkey: sessionData.sessionkey,
            wh_status:  sessionData.wh_status,
            wh_message: sessionData.wh_message,
            wh_qrcode:  sessionData.wh_qrcode,
            wh_connect: sessionData.wh_connect,
        };

        // Calcular delay com backoff exponencial limitado a 60s
        const delay = Math.min(60000, RECONNECTION_DELAY * Math.pow(2, attempts));

        console.log(`🔄 Tentando reconectar sessão ${session} (tentativa ${attempts + 1}/${MAX_RECONNECTION_ATTEMPTS})`);
        console.log(`   Aguardando ${delay}ms antes de reconectar...`);

        // Atualizar contador antes do setTimeout (sessão ainda existe aqui)
        Sessions.addInfoSession(session, { reconnectionAttempts: attempts + 1 });

        setTimeout(async () => {
            try {
                console.log(`🔄 Iniciando reconexão para sessão ${session}...`);

                if (!savedReq) {
                    console.error(`❌ req não disponível para reconexão da sessão ${session}`);
                    return;
                }

                // Fechar cliente antigo se ainda existir
                const currentData = Sessions.getSession(session);
                if (currentData && currentData.client) {
                    try {
                        await currentData.client.close();
                    } catch (e) {
                        console.log(`   Cliente já estava fechado`);
                    }
                }

                // Remover sessão antiga e recriar com metadados preservados
                Sessions.deleteSession(session);
                Sessions.checkAddUser(session); // ✅ Recriar entrada na sessão
                Sessions.addInfoSession(session, savedMetadata); // ✅ Restaurar sessionkey, apitoken, webhooks

                // Limpar lock files do Chromium antes de recriar a sessão
                // Se Chromium crasha (UNLAUNCHED), ele deixa o SingletonLock para trás.
                // Isso impede que o novo start leia o perfil correto e gera um novo QR Code vazio.
                const fs = require('fs');
                const path = require('path');
                const lockFiles = ['SingletonLock', 'SingletonCookie', 'SingletonSocket'];
                
                for (const file of lockFiles) {
                    const lockPath = path.join(__dirname, '..', 'tokens', session, file);
                    if (fs.existsSync(lockPath)) {
                        try {
                            fs.unlinkSync(lockPath);
                            console.log(`🧹 [RECONNECTION] Lock file removido: ${lockPath}`);
                        } catch (e) {
                            console.error(`❌ [RECONNECTION] Falha ao remover lock file ${lockPath}:`, e.message);
                        }
                    }
                }

                // Criar novo cliente WhatsApp
                await this.start(savedReq, savedRes, session);

                // ✅ Garantir que os metadados são preservados mesmo após o start()
                Sessions.addInfoSession(session, savedMetadata);

                console.log(`✅ Sessão ${session} reconectada com sucesso!`);

            } catch (error) {
                console.error(`❌ Erro ao reconectar sessão ${session}:`, error);
                // Tentar novamente se ainda houver tentativas
                await this.attemptReconnection(session);
            }
        }, delay);
    }

    // Health check periódico para detectar conexões mortas
    static startHealthCheck(session, client) {
        console.log(`[HEALTH CHECK] Iniciando monitoramento de saúde para sessão: ${session}`);

        const healthCheckInterval = setInterval(async () => {
            try {
                const state = await client.getConnectionState();

                if (state === 'CONNECTED') {
                    // Resetar contador de reconexão em caso de sucesso
                    const sessionData = Sessions.getSession(session);
                    if (sessionData && (sessionData.reconnectionAttempts || 0) > 0) {
                        Sessions.addInfoSession(session, { reconnectionAttempts: 0 });
                        console.log(`✅ [HEALTH] Sessão ${session} conectada. Contador resetado.`);
                    }
                } else if (state === 'CONFLICT' || state === 'UNPAIRED') {
                    console.warn(`⚠️ [HEALTH] Sessão ${session} em estado problemático: ${state}. Tentando reconectar...`);
                    await this.attemptReconnection(session);
                } else if (state === 'UNLAUNCHED' || state === 'TIMEOUT') {
                    console.warn(`⚠️ [HEALTH] Sessão ${session} em estado: ${state}. Tentando reconectar...`);
                    await this.attemptReconnection(session);
                }
                // OPENING e PAIRING são estados transitórios normais, não requerem ação
            } catch (error) {
                console.error(`❌ [HEALTH] Health check falhou para sessão ${session}:`, error.message);
            }
        }, HEALTH_CHECK_INTERVAL);

        // Armazenar referência ao intervalo para poder limpar depois
        Sessions.addInfoSession(session, {
            healthCheckInterval: healthCheckInterval
        });
    }
}