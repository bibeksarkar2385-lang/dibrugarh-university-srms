import React from 'react';
import { HostelOperationsDashboard } from './HostelOperationsDashboard';

interface ChiefWardenViewProps {
  onNavigateTab: (tabId: string) => void;
}

export const ChiefWardenView: React.FC<ChiefWardenViewProps> = ({ onNavigateTab }) => (
  <HostelOperationsDashboard onNavigateTab={onNavigateTab} audience="chief-warden" />
);
