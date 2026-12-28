import {
    createElement,
    Archive, ArchiveRestore, ArrowLeft, ArrowRight, Award, Ban, Bug, Calendar, Calendar1,
    CalendarDays, ChartArea, Check, ChevronDown, ChevronLeft, ChevronRight, CircleAlert,
    CircleCheck, CircleQuestionMark, ClipboardCheck, ClipboardList, Clock, Copy, Crown,
    Download, Eye, EyeOff, FastForward, FileDown, FilePenLine, FileText, Flag, FolderOpen,
    Gavel, GitBranch, HandHelping, Inbox, Info, KeyRound, LayoutDashboard, List, LoaderCircle,
    Lock, LogIn, LogOut, Mail, MessageCircleMore, Mic, Plus, Printer, RefreshCw, Save, Send,
    ShieldCheck, SquarePen, Star, Trash2, TriangleAlert, Trophy, Undo2, User, UserPlus,
    UserRoundCog, Users, X,
} from 'lucide';

// Keep the local bundle limited to the icons used by the app.
const icons = {
    Archive, ArchiveRestore, ArrowLeft, ArrowRight, Award, Ban, Bug, Calendar, Calendar1,
    CalendarDays, ChartArea, Check, ChevronDown, ChevronLeft, ChevronRight, CircleAlert,
    CircleCheck, CircleQuestionMark, ClipboardCheck, ClipboardList, Clock, Copy, Crown,
    Download, Eye, EyeOff, FastForward, FileDown, FilePenLine, FileText, Flag, FolderOpen,
    Gavel, GitBranch, HandHelping, Inbox, Info, KeyRound, LayoutDashboard, List, LoaderCircle,
    Lock, LogIn, LogOut, Mail, MessageCircleMore, Mic, Plus, Printer, RefreshCw, Save, Send,
    ShieldCheck, SquarePen, Star, Trash2, TriangleAlert, Trophy, Undo2, User, UserPlus,
    UserRoundCog, Users, X,
};

// Keep the host in place so changing an icon preserves listeners and focus.
class LucideIcon extends HTMLElement {
    static observedAttributes = ['name'];

    attributeChangedCallback(_, previous, name) {
        if (name === previous) return;
        const key = name?.replace(/(?:^|-)(\w)/g, (_, letter) => letter.toUpperCase());
        if (!Object.hasOwn(icons, key)) {
            this.replaceChildren();
            return;
        }

        this.replaceChildren(createElement(icons[key], {
            class: 'lucide lucide-' + name,
            'stroke-width': 3,
            'aria-hidden': 'true',
            focusable: 'false',
            width: '100%',
            height: '100%',
        }));
    }
}

customElements.define('lucide-icon', LucideIcon);
