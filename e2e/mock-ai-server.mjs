import http from 'node:http';

export const MOCK_AI_PORT = 8012;
export const MOCK_AI_HOST = '127.0.0.1';

function freshState() {
    return {
        mode: 'success',
        requests: 0,
        successCalls: 0,
        lastModel: null,
        lastAuthorization: null,
        lastPromptHasMetrics: false,
    };
}

async function readBody(req) {
    let raw = '';
    for await (const chunk of req) {
        raw += chunk;
        if (raw.length > 2_000_000) {
            throw new Error('Request body too large.');
        }
    }
    if (!raw) return null;
    try {
        return JSON.parse(raw);
    } catch {
        return raw;
    }
}

function sendJson(res, status, payload) {
    res.writeHead(status, {
        'Content-Type': 'application/json',
        'Cache-Control': 'no-store',
    });
    res.end(JSON.stringify(payload));
}

export async function startMockAiServer() {
    let state = freshState();

    const server = http.createServer(async (req, res) => {
        try {
            const url = new URL(req.url || '/', `http://${MOCK_AI_HOST}:${MOCK_AI_PORT}`);

            if (req.method === 'GET' && url.pathname === '/__mock/stats') {
                sendJson(res, 200, state);
                return;
            }

            if (req.method === 'POST' && url.pathname === '/__mock/reset') {
                state = freshState();
                sendJson(res, 200, state);
                return;
            }

            if (req.method === 'POST' && url.pathname === '/__mock/mode') {
                const body = await readBody(req);
                const mode = body?.mode;
                if (!['success', 'provider_error', 'invalid_output'].includes(mode)) {
                    sendJson(res, 400, { error: 'Invalid mock mode.' });
                    return;
                }
                state.mode = mode;
                sendJson(res, 200, { mode });
                return;
            }

            if (req.method === 'POST' && url.pathname === '/v1/responses') {
                const body = await readBody(req);
                state.requests += 1;
                state.lastModel = body?.model ?? null;
                state.lastAuthorization = req.headers.authorization || null;
                state.lastPromptHasMetrics = JSON.stringify(body?.input ?? '').includes('Aggregated store metrics');

                if (state.mode === 'provider_error') {
                    sendJson(res, 500, {
                        error: {
                            type: 'server_error',
                            message: 'Mock provider failure.',
                        },
                    });
                    return;
                }

                let text = 'This reply is not valid JSON.';
                if (state.mode === 'success') {
                    state.successCalls += 1;
                    const call = state.successCalls;
                    text = JSON.stringify({
                        summary: `Mock AI summary ${call} for the selected period.`,
                        recommendations: call === 1
                            ? ['Restock low stock items first.', 'Review peak-hour staffing.']
                            : ['Review the regenerated margin plan.', 'Follow up on open store credit.'],
                    });
                }

                sendJson(res, 200, {
                    id: `resp_mock_${state.requests}`,
                    object: 'response',
                    created_at: Math.floor(Date.now() / 1000),
                    status: 'completed',
                    model: state.lastModel || 'mock-retail-model',
                    output: [{
                        id: `msg_mock_${state.requests}`,
                        type: 'message',
                        status: 'completed',
                        role: 'assistant',
                        content: [{
                            type: 'output_text',
                            text,
                            annotations: [],
                        }],
                    }],
                    usage: {
                        input_tokens: 120,
                        output_tokens: 60,
                        total_tokens: 180,
                    },
                });
                return;
            }

            sendJson(res, 404, { error: 'Not found.' });
        } catch (error) {
            sendJson(res, 500, {
                error: {
                    type: 'mock_error',
                    message: error instanceof Error ? error.message : String(error),
                },
            });
        }
    });

    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(MOCK_AI_PORT, MOCK_AI_HOST, resolve);
    });

    return server;
}

export async function stopMockAiServer(server) {
    if (!server) return;
    await new Promise((resolve) => {
        server.close(() => resolve());
        server.closeAllConnections?.();
    });
}
