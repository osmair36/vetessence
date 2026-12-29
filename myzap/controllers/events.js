
/*
 * @Author: Eduardo Policarpo
 * @contact: +55 43996611437
 * @Date: 2021-05-10 18:09:49
 * @LastEditTime: 2021-06-07 03:18:01
 */
const fs = require('fs');
const mime = require('mime-types');
const webhooks = require('./webhooks');
const config = require('../config');

// Ensure files-received directory exists
if (!fs.existsSync('files-received')) {
    fs.mkdirSync('files-received');
}

module.exports = class Events {

    static async receiveMessage(session, client) {
        if (config.engine === '1') {
            client.on('message', async (message) => {
                try {
                    let type = message.type
                    let response = []
                    let fileName;
                    let buffer;

                    if (message.hasMedia == true || message.type == 'ptt' || message.type == 'document' || message.type == 'video' || message.type == 'image' || message.type == 'sticker') {
                        buffer = await message.downloadMedia();
                        if (buffer) {
                            var telefone = ((String(`${message.from}`).split('@')[0]).substr(2));
                            let date_ob = new Date();
                            let date = ("0" + date_ob.getDate()).slice(-2);
                            let month = ("0" + (date_ob.getMonth() + 1)).slice(-2);
                            let year = date_ob.getFullYear();
                            let miliseconds = date_ob.getMilliseconds();
                            fileName = `${telefone}-${year}${month}${date}-${miliseconds}.${mime.extension(buffer.mimetype)}`;
                        } else {
                            console.log('Buffer is undefined or empty for message type:', type);
                        }
                    }
                    switch (type) {

                        case 'chat':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'text',
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'image':
                        case 'sticker':
                        case 'audio':
                        case 'ptt':
                        case 'video':
                        case 'document':
                            if (buffer && buffer.data && fileName) {
                                fs.writeFile(`files-received/${fileName}`, buffer.data, { encoding: 'base64' }, (err) => {
                                    if (err) {
                                        console.error('Erro ao salvar arquivo:', err);
                                    } else {
                                        console.log('arquivo baixado!', fileName);
                                    }
                                });
                            }

                            // Construct response based on type
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": type,
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body || "",
                                "caption": message.caption != undefined ? message.caption : "",
                                "file": fileName,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                                "mimetype": message.mimetype
                            }
                            break;

                        case 'location':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'location',
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body,
                                "loc": message.loc,
                                "lat": message.lat,
                                "lng": message.lng,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'link':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'link',
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "thumbnail": message.thumbnail,
                                "title": message.title,
                                "description": message.description,
                                "url": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }
                            break;

                        case 'vcard':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'vcard',
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "contactName": message.vcardFormattedName,
                                "contactVcard": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'order':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'order',
                                "id": message.id._serialized,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": '',
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;
                    }
                    await webhooks.wh_messages(session, response)
                } catch (error) {
                    console.error(`[ERROR] Erro crítico ao processar mensagem na sessão ${session}:`, error);
                }
            });

        }
        else {
            // ENGINE 2 (WPPConnect)
            await client.onMessage(async message => {
                try {
                    let type = message.type
                    if (type == 'chat' && message.subtype == 'url') {
                        type = 'link'
                    } else if (type == 'chat' && !message.subtype) {
                        type = 'text'
                    }

                    let response = []
                    let buffer;
                    let fileName;

                    if (message.isMedia === true || message.isMMS === true || message.type == 'document' || message.type == 'ptt' || message.type == 'sticker') {
                        try {
                            buffer = await client.decryptFile(message);
                            if (buffer) {
                                var telefone = ((String(`${message.from}`).split('@')[0]).substr(2));
                                let date_ob = new Date();
                                let date = ("0" + date_ob.getDate()).slice(-2);
                                let month = ("0" + (date_ob.getMonth() + 1)).slice(-2);
                                let year = date_ob.getFullYear();
                                let miliseconds = date_ob.getMilliseconds();
                                fileName = `${telefone}-${year}${month}${date}-${miliseconds}.${mime.extension(message.mimetype)}`;
                            } else {
                                console.log('Buffer is undefined or empty for message type:', type);
                            }
                        } catch (e) {
                            console.error('Error decrypting file:', e);
                        }
                    }

                    switch (type) {

                        case 'text':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'text',
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'image':
                        case 'sticker':
                        case 'audio':
                        case 'ptt':
                        case 'video':
                        case 'document':
                            if (buffer && fileName && process.env.SAVE_MEDIA === 'true') {
                                fs.writeFile(`files-received/${fileName}`, buffer, (err) => {
                                    if (err) {
                                        console.error('Erro ao salvar arquivo:', err);
                                    } else {
                                        console.log('arquivo baixado!', fileName);
                                    }
                                });
                            }

                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": type,
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body || "",
                                "caption": message.caption != undefined ? message.caption : "",
                                "file": fileName,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                                "mimetype": message.mimetype
                            }
                            break;

                        case 'location':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'location',
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": message.body,
                                "loc": message.loc,
                                "lat": message.lat,
                                "lng": message.lng,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'link':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'link',
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "thumbnail": message.thumbnail,
                                "title": message.title,
                                "description": message.description,
                                "url": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }
                            break;

                        case 'vcard':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'vcard',
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "contactName": message.vcardFormattedName,
                                "contactVcard": message.body,
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;

                        case 'order':
                            response = {
                                "wook": 'RECEIVE_MESSAGE',
                                "type": 'order',
                                "id": message.id,
                                "session": session,
                                "isGroupMsg": message.isGroupMsg,
                                "author": message.author ? message.author : null,
                                "sender": (message.to && message.to.includes('@')) ? message.to.split('@')[0] : (message.to || 'unknown'),
                                "phone": (message.from && message.from.includes('@')) ? message.from.split('@')[0] : (message.from || 'unknown'),
                                "content": '',
                                "status": "RECEIVED",
                                "timestamp": message.timestamp,
                            }

                            break;
                    }

                    await webhooks.wh_messages(session, response)
                } catch (error) {
                    console.error(`[ERROR] Erro crítico ao processar mensagem na sessão ${session}:`, error);
                }
            })
        }
    }

    static statusMessage(session, client) {
        if (config.engine === '1') {
            client.on('message_ack', async (message, ack) => {
                let type = message.type

                let status
                switch (ack) {
                    case 0:
                        status = 'CLOCK'

                        break;

                    case -3:
                        status = 'CONTENT_GONE'

                        break;
                    case -4:
                        status = 'CONTENT_TOO_BIG'

                        break;

                    case -5:

                        status = 'CONTENT_UNUPLOADABLE'

                        break;

                    case -2:

                        status = 'EXPIRED'

                        break;
                    case -1:

                        status = 'FAILED'

                        break;
                    case -6:

                        status = 'INACTIVE'

                        break;
                    case -7:

                        status = 'MD_DOWNGRADE'

                        break;
                    case 4:

                        status = 'PLAYED'

                        break;
                    case 3:

                        status = 'READ'

                        break;
                    case 2:

                        status = 'RECEIVED'

                        break;
                    case 1:

                        status = 'SENT'

                        break;
                }

                let timestamp = Math.round(new Date().getTime() / 1000)
                let response = {
                    "wook": 'MESSAGE_STATUS',
                    "status": status,
                    "id": message.id._serialized,
                    "session": session,
                    "phone": message.id.remote.split("@")[0],
                    "content": message.body,
                    "timestamp": timestamp,
                    "type": type
                }

                await webhooks.wh_status(session, response)
            });
        }
        else {
            client.onAck(async ack => {
                let type = ack.type
                if (type == 'chat' && ack.subtype == 'url') {
                    type = 'link'
                } else if (type == 'chat' && !ack.subtype) {
                    type = 'text'
                }
                let status
                switch (ack.ack) {
                    case 0:
                        status = 'CLOCK'

                        break;

                    case -3:
                        status = 'CONTENT_GONE'

                        break;
                    case -4:
                        status = 'CONTENT_TOO_BIG'

                        break;

                    case -5:

                        status = 'CONTENT_UNUPLOADABLE'

                        break;

                    case -2:

                        status = 'EXPIRED'

                        break;
                    case -1:

                        status = 'FAILED'

                        break;
                    case -6:

                        status = 'INACTIVE'

                        break;
                    case -7:

                        status = 'MD_DOWNGRADE'

                        break;
                    case 4:

                        status = 'PLAYED'

                        break;
                    case 3:

                        status = 'READ'

                        break;
                    case 2:

                        status = 'RECEIVED'

                        break;
                    case 1:

                        status = 'SENT'

                        break;
                }

                let timestamp = Math.round(new Date().getTime() / 1000)
                let response = {
                    "wook": 'MESSAGE_STATUS',
                    "status": status,
                    "id": ack.id._serialized,
                    "session": session,
                    "phone": ack.id.remote.split("@")[0],
                    "content": ack.body,
                    "timestamp": timestamp,
                    "type": type
                }

                await webhooks.wh_status(session, response)

            });
        }
    }

    static statusConnection(session, client) {

        client.onStateChange((state) => {
            console.log(`[STATE CHANGE] Sessão ${session}: ${state}`);

            // Force whatsapp take over em caso de CONFLICT
            if ('CONFLICT'.includes(state)) {
                client.useHere();
                console.log(`✅ useHere() chamado automaticamente para sessão ${session}`);
            }

            // Detectar desconexão no WhatsApp
            if ('UNPAIRED'.includes(state)) {
                webhooks.wh_connect(session, 'disconnectedMobile');
                console.warn(`⚠️ WhatsApp desconectado no celular para sessão ${session}`);
            }

            // Outros estados de desconexão
            if (['UNLAUNCHED', 'TIMEOUT', 'DEPRECATED_VERSION'].includes(state)) {
                console.warn(`⚠️ Estado de desconexão detectado: ${state} para sessão ${session}`);
                webhooks.wh_connect(session, state.toLowerCase());
            }
        });

    }

}