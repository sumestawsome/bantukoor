import { useEffect, useState } from 'react';
import {
  Building2,
  Calendar,
  CalendarClock,
  ClipboardList,
  Mail,
  MessageCircle,
  Phone,
  Shield,
} from 'lucide-react';
import {
  Avatar,
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Heading,
  Modal,
  Skeleton,
  StatusDot,
  Text,
} from '@/components/ui';
import api from '../../lib/api';
import {
  EVENT_ROLE_LABELS,
  getAccountStatusMeta,
  getGlobalRoleMeta,
  getTaskPriorityMeta,
  getTaskStatusMeta,
} from '../../lib/statusStyles';

function formatEventMemberLabel(em) {
  const roleTitle =
    em.sie_name ||
    EVENT_ROLE_LABELS[em.role_in_event] ||
    em.role_in_event ||
    'Panitia';
  const eventName = em.event?.name?.includes('(FGS)')
    ? 'FGS'
    : em.event?.name || 'Acara';
  return `${roleTitle} - ${eventName}`;
}

export default function MemberDetailModal({ member, onClose }) {
  const [detailState, setDetailState] = useState({
    id: null,
    data: null,
  });

  useEffect(() => {
    if (!member?.id) return undefined;
    let cancelled = false;

    api
      .get(`/members/${member.id}`)
      .then((res) => {
        if (cancelled) return;
        setDetailState({
          id: member.id,
          data: res.data?.data || member,
        });
      })
      .catch(() => {
        if (cancelled) return;
        setDetailState({
          id: member.id,
          data: member,
        });
      });

    return () => {
      cancelled = true;
    };
  }, [member]);

  if (!member) return null;

  const isLoading = detailState.id !== member.id;
  const profile =
    detailState.id === member.id && detailState.data ? detailState.data : member;

  const statusMeta = getAccountStatusMeta(profile.is_active);
  const roleMeta = getGlobalRoleMeta(profile.global_role);
  const divMember = profile.division_members?.[0];
  const divisionSlug =
    divMember?.division?.slug || profile.division?.slug || 'humas_media_kreatif';
  const divisionRole = divMember?.role_in_division || 'anggota';
  const eventMembers = Array.isArray(profile.event_members)
    ? profile.event_members
    : [];
  const assignedTasks = Array.isArray(profile.tasks) ? profile.tasks : [];
  const waDigits = (profile.whatsapp_number || '').replace(/\D/g, '');

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="lg"
      subtitle="DIREKTORI ANGGOTA & RBAC"
      title="Detail Profil & Penugasan Anggota"
      footer={
        <Button variant="white" size="sm" onClick={onClose}>
          Tutup
        </Button>
      }
    >
      <div className="space-y-5 text-xs">
        {/* Profil Utama */}
        <div className="flex flex-wrap items-start justify-between gap-4 pb-4 border-b border-slate-200">
          <div className="flex items-start gap-3.5 min-w-0">
            <Avatar name={profile.name} src={profile.avatar_url || ''} size="lg" tone="black" />
            <div className="min-w-0 space-y-1">
              <Heading level={3} className="text-base">
                {profile.name}
              </Heading>
              <div className="flex items-center gap-1.5 text-slate-600 font-mono">
                <Mail className="size-3.5 text-slate-400" />
                <span>{profile.email}</span>
              </div>
              <div className="flex items-center gap-1.5 text-slate-600 font-mono">
                <Phone className="size-3.5 text-[#F97316]" />
                <span>{profile.whatsapp_number || '-'}</span>
              </div>
            </div>
          </div>

          <div className="flex flex-col items-end gap-2">
            <StatusDot
              label={statusMeta.label}
              tone={profile.is_active ? 'success' : 'neutral'}
            />
            {waDigits && (
              <a
                href={`https://wa.me/${waDigits}`}
                target="_blank"
                rel="noopener noreferrer"
              >
                <Button
                  variant="primary"
                  size="sm"
                  leftIcon={<MessageCircle className="size-3.5" />}
                >
                  Chat WhatsApp
                </Button>
              </a>
            )}
          </div>
        </div>

        {/* Role Divisi & Global */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-1.5">
            <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase text-slate-500">
              <Shield className="size-3.5 text-[#0C8C5E]" />
              <span>Role Global</span>
            </div>
            <Badge variant={profile.global_role === 'super_admin' ? 'black' : 'primary'}>
              {roleMeta.label}
            </Badge>
          </div>

          <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-1.5">
            <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase text-slate-500">
              <Building2 className="size-3.5 text-[#F97316]" />
              <span>Keanggotaan Divisi</span>
            </div>
            <Text variant="mono" className="font-bold text-slate-900">
              {divisionSlug} ({divisionRole})
            </Text>
          </div>
        </div>

        {/* Kepanitiaan Acara */}
        <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-2">
          <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase text-slate-500">
            <Calendar className="size-3.5 text-[#F97316]" />
            <span>Kepanitiaan Acara</span>
          </div>
          {eventMembers.length === 0 ? (
            <Text variant="muted">Belum terdaftar pada kepanitiaan acara khusus.</Text>
          ) : (
            <div className="flex flex-wrap gap-1.5">
              {eventMembers.map((em) => (
                <Badge key={em.id} variant="outline">
                  {formatEventMemberLabel(em)}
                </Badge>
              ))}
            </div>
          )}
        </div>

        {/* Daftar Jobdesk yang Dipegang */}
        <Card>
          <CardHeader className="px-4 py-3 flex items-center justify-between">
            <div className="flex items-center gap-2">
              <ClipboardList className="size-4 text-[#0C8C5E]" />
              <CardTitle className="text-xs uppercase tracking-wider">
                Jobdesk yang Dipegang
              </CardTitle>
            </div>
            <Badge variant="neutral">{assignedTasks.length} Tugas</Badge>
          </CardHeader>

          <CardContent className="p-0">
            {isLoading ? (
              <div className="p-5">
                <Skeleton variant="text" lines={3} />
              </div>
            ) : assignedTasks.length === 0 ? (
              <div className="p-6 text-center text-slate-500">
                Belum ada jobdesk aktif yang ditugaskan kepada anggota ini.
              </div>
            ) : (
              <div className="divide-y divide-slate-200">
                {assignedTasks.map((task) => {
                  const priorityMeta = getTaskPriorityMeta(task.priority);
                  const taskStatusMeta = getTaskStatusMeta(task.status);
                  const deadlineLabel = task.deadline
                    ? task.deadline.slice(0, 16).replace('T', ' ')
                    : 'Tanpa tenggat';

                  return (
                    <div key={task.id} className="p-3.5 space-y-1.5">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="font-bold text-slate-900">{task.name}</div>
                        <div className="flex items-center gap-1.5">
                          <Badge variant={task.priority === 'kritis' ? 'danger' : 'secondary'}>
                            {priorityMeta.label}
                          </Badge>
                          <Badge variant={task.status === 'approved' ? 'success' : 'neutral'}>
                            {taskStatusMeta.label}
                          </Badge>
                        </div>
                      </div>

                      <div className="flex flex-wrap items-center gap-3 text-[11px] font-mono text-slate-500">
                        <span>Acara: {task.event?.name || 'Tugas Divisi'}</span>
                        <span>|</span>
                        <span className="inline-flex items-center gap-1">
                          <CalendarClock className="size-3 text-[#F97316]" />
                          <span>{deadlineLabel}</span>
                        </span>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </Modal>
  );
}
