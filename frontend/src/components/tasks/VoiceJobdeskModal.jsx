import { useEffect, useRef, useState } from 'react';
import {
  Clock,
  Loader2,
  Mic,
  MicOff,
  Sparkles,
  Volume2,
} from 'lucide-react';
import {
  Alert,
  Button,
  Modal,
  Select,
  StatusDot,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import api from '../../lib/api';

const SAMPLE_TRANSCRIPT =
  'Tolong ipang buatkan pamflet pendaftaran FGS besok jam 5 sore; lalu sila desain sertifikat panitia FGS; kemudian anin buat twibbon peserta MKMB; terus cici bikin feed instagram open recruitment lusa.';

export default function VoiceJobdeskModal({
  events = [],
  divisions = [],
  defaultEventId = '',
  onClose,
  onParsed,
}) {
  const toast = useToast();
  const [targetType, setTargetType] = useState(events.length > 0 ? 'acara' : 'divisi');
  const [eventId, setEventId] = useState(() => {
    if (defaultEventId) return String(defaultEventId);
    return events[0]?.id ? String(events[0].id) : '';
  });
  const [divisionId, setDivisionId] = useState(() => {
    const humas = divisions.find((d) => d.slug === 'humas_media_kreatif') || divisions[0];
    return humas?.id ? String(humas.id) : '';
  });

  const [transcript, setTranscript] = useState('');
  const [isRecording, setIsRecording] = useState(false);
  const [recordingSeconds, setRecordingSeconds] = useState(0);
  const [isTranscribing, setIsTranscribing] = useState(false);
  const [transcribeNotice, setTranscribeNotice] = useState(null);
  const [speechError, setSpeechError] = useState(null);
  const [submitError, setSubmitError] = useState(null);
  const [isExtracting, setIsExtracting] = useState(false);

  const mediaRecorderRef = useRef(null);
  const audioChunksRef = useRef([]);
  const timerIntervalRef = useRef(null);
  const streamRef = useRef(null);

  useEffect(() => {
    return () => {
      if (timerIntervalRef.current) clearInterval(timerIntervalRef.current);
      if (mediaRecorderRef.current && mediaRecorderRef.current.state !== 'inactive') {
        try {
          mediaRecorderRef.current.stop();
        } catch {
          // ignore
        }
      }
      if (streamRef.current) {
        streamRef.current.getTracks().forEach((track) => track.stop());
      }
    };
  }, []);

  const formatTimer = (totalSeconds) => {
    const mins = Math.floor(totalSeconds / 60);
    const secs = totalSeconds % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
  };

  const stopMediaRecording = () => {
    if (timerIntervalRef.current) {
      clearInterval(timerIntervalRef.current);
      timerIntervalRef.current = null;
    }

    if (mediaRecorderRef.current && mediaRecorderRef.current.state !== 'inactive') {
      try {
        mediaRecorderRef.current.stop();
      } catch {
        // ignore
      }
    }
    setIsRecording(false);
  };

  const sendAudioForTranscription = async (blob) => {
    setIsTranscribing(true);
    setTranscribeNotice(null);
    try {
      const formData = new FormData();
      formData.append('audio', blob, 'recording.webm');

      const res = await api.post('/tasks/ai-transcribe', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      const text = res.data?.data?.text || '';
      const provider = res.data?.data?.provider || 'Groq Whisper';
      const model = res.data?.data?.model || 'whisper-large-v3-turbo';

      if (text.trim()) {
        setTranscript((prev) => {
          const sep = prev.trim() ? '\n' : '';
          return `${prev.trim()}${sep}${text.trim()}`;
        });
        const msg = `Berhasil ditranskripsikan via ${provider.toUpperCase()} (${model})`;
        setTranscribeNotice(msg);
        toast.success(msg);
      } else {
        setSpeechError('Audio terekam tetapi tidak ada suara terdeteksi.');
      }
    } catch (err) {
      const msg =
        err?.response?.data?.message ||
        'Gagal mentranskripsikan audio rekaman. Anda tetap dapat mengetik atau menempel transkrip secara manual.';
      setSpeechError(msg);
      toast.error(msg);
    } finally {
      setIsTranscribing(false);
    }
  };

  const startMediaRecording = async () => {
    setSpeechError(null);
    setSubmitError(null);
    setTranscribeNotice(null);
    audioChunksRef.current = [];

    if (!navigator?.mediaDevices?.getUserMedia) {
      setSpeechError(
        'Browser Anda tidak mendukung perekaman mikrofon. Silakan ketik atau tempel catatan teks.'
      );
      return;
    }

    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      streamRef.current = stream;

      const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
        ? 'audio/webm;codecs=opus'
        : MediaRecorder.isTypeSupported('audio/webm')
          ? 'audio/webm'
          : MediaRecorder.isTypeSupported('audio/ogg')
            ? 'audio/ogg'
            : '';

      const options = mimeType ? { mimeType } : {};
      const recorder = new MediaRecorder(stream, options);
      mediaRecorderRef.current = recorder;

      recorder.ondataavailable = (event) => {
        if (event.data && event.data.size > 0) {
          audioChunksRef.current.push(event.data);
        }
      };

      recorder.onstop = async () => {
        if (streamRef.current) {
          streamRef.current.getTracks().forEach((track) => track.stop());
          streamRef.current = null;
        }

        const audioBlob = new Blob(audioChunksRef.current, {
          type: mimeType || 'audio/webm',
        });

        if (audioBlob.size > 1000) {
          await sendAudioForTranscription(audioBlob);
        }
      };

      recorder.start(250);
      setIsRecording(true);
      setRecordingSeconds(0);

      timerIntervalRef.current = setInterval(() => {
        setRecordingSeconds((prev) => prev + 1);
      }, 1000);
    } catch (err) {
      const errName = err?.name || '';
      if (errName === 'NotAllowedError' || errName === 'PermissionDeniedError') {
        setSpeechError(
          'Izin akses mikrofon ditolak oleh browser. Harap izinkan mikrofon untuk merekam suara.'
        );
      } else {
        setSpeechError(
          `Gagal memulai perekaman mikrofon: ${err.message || 'Perangkat tidak tersedia'}`
        );
      }
      setIsRecording(false);
    }
  };

  const handleToggleRecording = () => {
    if (isRecording) {
      stopMediaRecording();
    } else {
      startMediaRecording();
    }
  };

  const handleExtract = async (e) => {
    e.preventDefault();
    if (isRecording) {
      stopMediaRecording();
    }

    const cleanText = transcript.trim();
    if (cleanText.length < 3) {
      setSubmitError('Isi atau rekam transkrip daftar job desk terlebih dahulu.');
      return;
    }

    setSubmitError(null);
    setIsExtracting(true);

    try {
      const payload = {
        transcript: cleanText,
        target_type: targetType,
        event_id: targetType === 'acara' && eventId ? Number(eventId) : null,
        division_id: divisionId ? Number(divisionId) : null,
      };

      const res = await api.post('/tasks/ai-parse', payload);
      const parsedData = res.data?.data;

      if (!parsedData || !Array.isArray(parsedData.tasks) || parsedData.tasks.length === 0) {
        setSubmitError(
          'Tidak ditemukan job desk yang relevan dari transkrip tersebut. Tambahkan detail tugas lalu coba lagi.'
        );
        setIsExtracting(false);
        return;
      }

      onParsed(parsedData, cleanText);
    } catch (error) {
      const msg =
        error?.response?.data?.message ||
        'Gagal mengekstrak transkrip menggunakan AI Multi-Provider Parser.';
      setSubmitError(msg);
      toast.error(msg);
      setIsExtracting(false);
    }
  };

  const handleClose = () => {
    if (isRecording) stopMediaRecording();
    onClose();
  };

  return (
    <Modal
      isOpen={true}
      onClose={handleClose}
      size="lg"
      subtitle="AI MULTI-PROVIDER STT & EXTRACTOR"
      title="Input Suara AI & Ekstraksi Job Desk"
      footer={
        <>
          <Button variant="white" size="sm" onClick={handleClose} disabled={isExtracting}>
            Batal
          </Button>
          <Button
            type="submit"
            form="voice-jobdesk-form"
            variant="secondary"
            size="sm"
            loading={isExtracting}
            disabled={isTranscribing || !transcript.trim()}
            leftIcon={<Sparkles className="size-3.5" />}
          >
            {isExtracting ? 'Mengekstrak Tugas via AI...' : 'Ekstrak dengan AI'}
          </Button>
        </>
      }
    >
      <form id="voice-jobdesk-form" onSubmit={handleExtract} className="space-y-4">
        {/* Pilihan Target Acara / Divisi */}
        <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-3">
          <Text variant="label" className="text-[10px] text-slate-500">
            Target Acara / Divisi
          </Text>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <Select
              label="Lingkup Penugasan"
              value={targetType}
              onChange={(e) => setTargetType(e.target.value)}
              options={[
                { value: 'acara', label: 'Acara Kepanitiaan' },
                { value: 'divisi', label: 'Divisi Program Kerja' },
              ]}
            />

            {targetType === 'acara' ? (
              <Select
                label="Pilih Acara Target"
                placeholder="-- Umum / Tanpa Acara Spesifik --"
                value={eventId}
                onChange={(e) => setEventId(e.target.value)}
                options={events.map((ev) => ({
                  value: String(ev.id),
                  label: ev.name,
                }))}
              />
            ) : (
              <Select
                label="Pilih Divisi Target"
                value={divisionId}
                onChange={(e) => setDivisionId(e.target.value)}
                options={divisions.map((div) => ({
                  value: String(div.id),
                  label: div.name,
                }))}
              />
            )}
          </div>
        </div>

        {/* Panel Perekam Mikrofon */}
        <div className="p-4 border border-slate-200 bg-white space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="space-y-0.5">
              <div className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                <Volume2 className="size-4 text-[#0C8C5E]" />
                <span>Perekam Suara AI (Groq Whisper-Large-v3-Turbo)</span>
              </div>
              <Text variant="muted" className="text-[11px]">
                Tekan rekam lalu sebutkan tugas, nama PIC, dan tenggat waktu secara alami.
              </Text>
            </div>

            <Button
              variant={isRecording ? 'danger' : 'primary'}
              size="md"
              disabled={isTranscribing}
              leftIcon={isRecording ? <MicOff className="size-3.5" /> : <Mic className="size-3.5" />}
              onClick={handleToggleRecording}
            >
              {isRecording
                ? `Hentikan Rekam (${formatTimer(recordingSeconds)})`
                : 'Mulai Rekam Suara'}
            </Button>
          </div>

          {isRecording && (
            <div className="p-3 bg-red-50 border border-red-200 flex items-center justify-between text-xs text-red-800">
              <StatusDot label="Sedang merekam suara..." tone="danger" pulse bordered={false} />
              <div className="flex items-center gap-1.5 font-mono tabular-nums text-red-700">
                <Clock className="size-3.5" />
                <span>{formatTimer(recordingSeconds)}</span>
              </div>
            </div>
          )}

          {isTranscribing && (
            <div className="p-3 bg-[#F97316]/10 border border-[#F97316]/30 text-xs text-slate-800 flex items-center gap-2">
              <Loader2 className="size-4 animate-spin text-[#F97316] shrink-0" />
              <span>Mentranskripsikan audio dengan Groq Whisper STT...</span>
            </div>
          )}

          {transcribeNotice && !isTranscribing && (
            <Alert variant="success">{transcribeNotice}</Alert>
          )}

          {speechError && <Alert variant="danger">{speechError}</Alert>}
        </div>

        {/* Textarea Transkrip */}
        <div className="space-y-1.5">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <Text variant="label" className="text-[10px] text-slate-600">
              Transkrip Suara / Teks Catatan Rapat (Bisa Diedit Manual)
            </Text>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setTranscript(SAMPLE_TRANSCRIPT)}
              className="text-[#F97316] underline"
            >
              Gunakan Contoh Catatan Rapat
            </Button>
          </div>

          <Textarea
            rows={5}
            value={transcript}
            onChange={(e) => setTranscript(e.target.value)}
            placeholder="Contoh: Tolong ipang buat pamflet oprec FGS besok jam 5 sore..."
            className="font-mono"
            showCount
          />
        </div>

        {submitError && <Alert variant="danger">{submitError}</Alert>}
      </form>
    </Modal>
  );
}
