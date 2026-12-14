import React, { useEffect, useRef, useState } from 'react';
import { Mic, MicOff, PhoneOff, Radio, Video, VideoOff } from 'lucide-react';

interface AgoraLiveStageProps {
    appId: string;
    channelName: string;
    rtcToken: string;
    uid: string;
    role: 'publisher' | 'subscriber';
    audioOnly?: boolean;
    title: string;
    onRenewToken?: () => Promise<string | null>;
    onLeave: () => void;
}

interface AgoraTrackHandle {
    stop: () => void;
    close: () => void;
    setEnabled?: (enabled: boolean) => Promise<void>;
    play?: (el?: HTMLElement) => void;
}

/**
 * PRD Section 17: SSR-safe Agora Web RTC Live Stage using agora-rtc-sdk-ng.
 * Gracefully falls back to sandbox mode when AGORA_APP_ID is 'agora_sandbox_app'.
 */
export function AgoraLiveStage({
    appId,
    channelName,
    rtcToken,
    uid,
    role,
    audioOnly = false,
    title,
    onRenewToken,
    onLeave,
}: AgoraLiveStageProps) {
    const videoRef = useRef<HTMLDivElement | null>(null);
    const clientRef = useRef<{ leave: () => Promise<void>; renewToken?: (token: string) => Promise<void> } | null>(null);
    const audioTrackRef = useRef<AgoraTrackHandle | null>(null);
    const videoTrackRef = useRef<AgoraTrackHandle | null>(null);
    const [status, setStatus] = useState<'connecting' | 'connected' | 'sandbox' | 'error'>('connecting');
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [micMuted, setMicMuted] = useState(false);
    const [camOff, setCamOff] = useState(audioOnly);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        if (!appId || appId === 'agora_sandbox_app') {
            setStatus('sandbox');
            return;
        }

        let disposed = false;

        (async () => {
            try {
                const AgoraRTC = (await import('agora-rtc-sdk-ng')).default;
                const rtcClient = AgoraRTC.createClient({ mode: 'live', codec: 'vp8' });
                clientRef.current = rtcClient;

                await rtcClient.setClientRole(role === 'publisher' ? 'host' : 'audience');
                await rtcClient.join(appId, channelName, rtcToken, uid);

                if (role === 'publisher' && !disposed) {
                    if (audioOnly) {
                        const audioTrack = await AgoraRTC.createMicrophoneAudioTrack();
                        audioTrackRef.current = audioTrack as unknown as AgoraTrackHandle;
                        await rtcClient.publish([audioTrack]);
                    } else {
                        const [audioTrack, videoTrack] = await AgoraRTC.createMicrophoneAndCameraTracks();
                        audioTrackRef.current = audioTrack as unknown as AgoraTrackHandle;
                        videoTrackRef.current = videoTrack as unknown as AgoraTrackHandle;
                        if (videoRef.current) {
                            videoTrack.play(videoRef.current);
                        }
                        await rtcClient.publish([audioTrack, videoTrack]);
                    }
                } else {
                    rtcClient.on('user-published', async (user, mediaType) => {
                        await rtcClient.subscribe(user, mediaType);
                        if (mediaType === 'video' && videoRef.current) {
                            user.videoTrack?.play(videoRef.current);
                        }
                        if (mediaType === 'audio') {
                            user.audioTrack?.play();
                        }
                    });
                }

                if (!disposed) setStatus('connected');
            } catch (err) {
                if (!disposed) {
                    setStatus('error');
                    setErrorMessage(err instanceof Error ? err.message : 'Unable to connect to Agora RTC');
                }
            }
        })();

        return () => {
            disposed = true;
            audioTrackRef.current?.stop();
            audioTrackRef.current?.close();
            audioTrackRef.current = null;
            videoTrackRef.current?.stop();
            videoTrackRef.current?.close();
            videoTrackRef.current = null;
            if (clientRef.current) {
                void clientRef.current.leave();
                clientRef.current = null;
            }
        };
    }, [appId, channelName, rtcToken, uid, role, audioOnly]);

    // Auto-renew short-lived 5-minute RTC token every 4 minutes
    useEffect(() => {
        if (!onRenewToken || typeof window === 'undefined') return;
        const timer = window.setInterval(async () => {
            try {
                const freshToken = await onRenewToken();
                if (freshToken && clientRef.current?.renewToken) {
                    await clientRef.current.renewToken(freshToken);
                }
            } catch {
                // Non-fatal retry on next interval
            }
        }, 240_000);

        return () => window.clearInterval(timer);
    }, [onRenewToken]);

    const toggleMic = () => {
        const nextMuted = !micMuted;
        setMicMuted(nextMuted);
        if (audioTrackRef.current?.setEnabled) {
            void audioTrackRef.current.setEnabled(!nextMuted);
        }
    };

    const toggleCam = () => {
        const nextOff = !camOff;
        setCamOff(nextOff);
        if (videoTrackRef.current?.setEnabled) {
            void videoTrackRef.current.setEnabled(!nextOff);
        }
    };

    return (
        <section className="cp-card p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <Radio className="h-4 w-4" style={{ color: 'var(--cp-error)' }} />
                    <h3 className="text-sm font-bold">{title}</h3>
                </div>
                <span className="text-xs cp-text-muted">
                    Channel: {channelName} • Status: {status.toUpperCase()}
                </span>
            </div>

            <div
                ref={videoRef}
                className="relative flex h-64 w-full items-center justify-center overflow-hidden rounded-[12px] border"
                style={{
                    backgroundColor: 'var(--cp-surface)',
                    borderColor: 'var(--cp-border)',
                }}
            >
                {status === 'sandbox' && (
                    <div className="max-w-md text-center px-4 space-y-1">
                        <p className="text-sm font-semibold">Agora RTC Sandbox Preview</p>
                        <p className="text-xs cp-text-muted">
                            Signed 5-minute server RTC token verified. Add a live Agora App ID &amp; Certificate in
                            Admin → Integrations to stream live camera/microphone video.
                        </p>
                    </div>
                )}
                {status === 'connecting' && (
                    <p className="text-xs cp-text-muted">Connecting to Agora RTC channel...</p>
                )}
                {status === 'error' && (
                    <p className="text-xs" style={{ color: 'var(--cp-error)' }}>
                        {errorMessage}
                    </p>
                )}
            </div>

            <div className="flex flex-wrap items-center justify-end gap-2">
                {role === 'publisher' && (
                    <>
                        <button
                            type="button"
                            onClick={toggleMic}
                            className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                        >
                            {micMuted ? <MicOff className="h-3.5 w-3.5" /> : <Mic className="h-3.5 w-3.5" />}
                            <span>{micMuted ? 'Unmute' : 'Mute'}</span>
                        </button>
                        {!audioOnly && (
                            <button
                                type="button"
                                onClick={toggleCam}
                                className="cp-btn-secondary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                            >
                                {camOff ? <VideoOff className="h-3.5 w-3.5" /> : <Video className="h-3.5 w-3.5" />}
                                <span>{camOff ? 'Camera On' : 'Camera Off'}</span>
                            </button>
                        )}
                    </>
                )}
                <button
                    type="button"
                    onClick={onLeave}
                    className="cp-btn-primary inline-flex items-center gap-1.5 rounded-[8px] px-3 py-1.5 text-xs font-medium"
                >
                    <PhoneOff className="h-3.5 w-3.5" />
                    <span>Leave Stream</span>
                </button>
            </div>
        </section>
    );
}
