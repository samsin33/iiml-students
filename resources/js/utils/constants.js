import { BarChart3, FileText, History, LayoutDashboard, Settings, ShieldAlert, Sparkles, Target, Upload, Users } from 'lucide-react';

export const NAVIGATION = [
    { to: '/', label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: '/upload', label: 'Upload Dataset', icon: Upload },
    { to: '/imports', label: 'Import History', icon: History },
    { to: '/students', label: 'Students', icon: Users },
    { to: '/analytics', label: 'Performance Analytics', icon: BarChart3 },
    { to: '/learning-gaps', label: 'Learning Gaps', icon: Target },
    { to: '/risk', label: 'Risk Analysis', icon: ShieldAlert },
    { to: '/ai', label: 'AI Recommendations', icon: Sparkles },
    { to: '/reports', label: 'Reports', icon: FileText },
    { to: '/settings', label: 'Settings', icon: Settings },
];

export const FILTER_KEYS = ['class_id', 'subject_id', 'assessment_id', 'date_from', 'date_to', 'risk_category'];
