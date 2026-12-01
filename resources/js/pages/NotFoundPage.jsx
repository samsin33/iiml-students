import { Compass } from 'lucide-react';
import { ButtonLink } from '../components/common/Button';
import { EmptyState } from '../components/common/States';

export default function NotFoundPage() {
    return (
        <EmptyState
            icon={Compass}
            title="Page not found"
            description="The page you are looking for does not exist or has moved."
            actions={<ButtonLink to="/">Go to the dashboard</ButtonLink>}
        />
    );
}
