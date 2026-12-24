export type SpaceKind = 'personal_library' | 'school_library' | 'course';

export type NewMenuItem =
    | 'folder'
    | 'upload'
    | 'upload_folder'
    | 'material'
    | 'assignment'
    | 'h5p'
    | 'link'
    | 'topic'
    | 'from_library'
    | 'from_kolibri'
    | 'announcement'
    | 'event'
    | 'add_members'
    | 'course'
    | 'join_course'
    | 'user'
    | 'import_users';

export type SpaceRef = { id: number; kind: SpaceKind; name: string };

/**
 * Sent by every page (see App\Support\CreationContext) so the "+ Baru"
 * button knows where new content is saved.
 */
export type CreationContext = {
    space: SpaceRef | null;
    folder: { id: number; name: string } | null;
    topic: { id: number; name: string } | null;
    allowed: NewMenuItem[];
    canAlsoSaveToLibrary: boolean;
};

/** A place new content is saved to: a library folder or a class topic. */
export type Destination = {
    space: SpaceRef;
    folder: { id: number; name: string } | null;
    topic: { id: number; name: string } | null;
};

/** Places the user may save to, for the location picker. */
export type DestinationOptions = {
    libraries: {
        space: SpaceRef;
        folders: { id: number; name: string; label: string; depth: number }[];
    }[];
    courses: { space: SpaceRef; topics: { id: number; name: string }[] }[];
};

export type ItemType = 'material' | 'assignment' | 'h5p' | 'file' | 'link';

export type AttachmentPreview = 'image' | 'video' | 'audio' | 'pdf' | null;

export type Attachment = {
    id: number;
    kind: 'file' | 'link';
    name: string;
    size: number | null;
    preview: AttachmentPreview;
    url: string;
};

export type ItemSummary = {
    id: number;
    type: ItemType;
    title: string;
    topicId: number | null;
    folderId: number | null;
    isPublished: boolean;
    isScheduled: boolean;
    publishedAt: string | null;
    createdAt: string | null;
    dueAt: string | null;
    url: string | null;
    file: Attachment | null;
};

export type FolderSummary = { id: number; name: string };

export type Topic = { id: number; name: string };

export type CourseSummary = {
    id: number;
    name: string;
    section: string | null;
    subject: string | null;
    isArchived: boolean;
    archivedAt: string | null;
};

export type CourseHeader = CourseSummary & {
    joinCode: string | null;
    canManage: boolean;
};

export type SubmissionStatus = 'assigned' | 'draft' | 'turned_in' | 'returned';

export type GradeCategory =
    | 'assignment'
    | 'exam'
    | 'midterm'
    | 'final_exam'
    | 'practice'
    | 'other';

export type GradeCategoryOption = {
    value: GradeCategory;
    label: string;
};

export type GradeColumn = {
    key: string;
    kind: 'assignment' | 'column';
    id: number;
    title: string;
    category: GradeCategory;
    categoryLabel: string;
    maxPoints: number;
    date: string | null;
    isPublished: boolean;
    topic: string | null;
    unreturnedCount: number;
    average: number | null;
};

export type GradeCell = {
    score: number | null;
    status: SubmissionStatus | null;
    isLate: boolean;
    note: string | null;
    returned: boolean;
};

export type GradeStudentRow = {
    id: number;
    name: string;
    username: string;
    cells: Record<string, GradeCell>;
    average: number | null;
    gradedCount: number;
};

export type StudentGradeItem = {
    key: string;
    kind: 'assignment' | 'column';
    id: number;
    title: string;
    categoryLabel: string;
    maxPoints: number;
    date: string | null;
    status: SubmissionStatus | null;
    score: number | null;
    note: string | null;
};

export type CommentItem = {
    id: number;
    body: string;
    author: string | null;
    authorRole: string | null;
    date: string | null;
    canDelete: boolean;
};

/** One line of the recap table: a task and what the student did with it. */
export type TaskRow = {
    id: number;
    type: 'assignment' | 'h5p';
    typeLabel: string;
    title: string;
    topic: string | null;
    courseName: string;
    dueAt: string | null;
    done: boolean;
    late: boolean;
    overdue: boolean;
    statusLabel: string;
    timing: string | null;
    doneAt: string | null;
    files: number;
    attempts: number;
    score: number | null;
    maxPoints: number | null;
    feedback: string | null;
    url: string;
};

export type CalendarEventKind = 'activity' | 'exam' | 'meeting' | 'holiday';

export type CalendarEvent = {
    id: number;
    kind: CalendarEventKind;
    title: string;
    description: string | null;
    location: string | null;
    allDay: boolean;
    spaceId: number | null;
    canEdit: boolean;
};

/** Dates are school days ("2026-12-24"), times are school time ("07:30"). */
export type CalendarEntry = {
    key: string;
    kind:
        | CalendarEventKind
        | 'assignment'
        | 'h5p'
        | 'publish'
        | 'lesson'
        | 'attendance';
    title: string;
    courseId: number | null;
    courseName: string | null;
    date: string;
    endDate: string;
    time: string | null;
    endTime: string | null;
    state: 'done' | 'overdue' | 'pending' | null;
    note: string | null;
    url: string | null;
    event: CalendarEvent | null;
};
