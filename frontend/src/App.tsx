import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { ProtectedRoute } from './components/ProtectedRoute';
import { AuthProvider } from './context/AuthContext';
import { AccountSettingsPage } from './pages/AccountSettingsPage';
import { BusinessResearchPage } from './pages/BusinessResearchPage';
import { DashboardPage } from './pages/DashboardPage';
import { LandingPage } from './pages/LandingPage';
import { LoginPage } from './pages/LoginPage';
import { OnboardingWizardPage } from './pages/OnboardingWizardPage';
import { PublishedWebsitePage } from './pages/PublishedWebsitePage';
import { RegisterPage } from './pages/RegisterPage';
import { WebsiteEditorPage } from './pages/WebsiteEditorPage';
import { WebsitePreviewPage } from './pages/WebsitePreviewPage';

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<LandingPage />} />
          <Route path="/login" element={<LoginPage />} />
          <Route path="/register" element={<RegisterPage />} />
          <Route path="/sites/:slug" element={<PublishedWebsitePage />} />

          <Route element={<ProtectedRoute />}>
            <Route path="/dashboard" element={<DashboardPage />} />
            <Route path="/onboarding" element={<OnboardingWizardPage />} />
            <Route path="/businesses/:id/research" element={<BusinessResearchPage />} />
            <Route path="/websites/:id/edit" element={<WebsiteEditorPage />} />
            <Route path="/websites/:id/preview" element={<WebsitePreviewPage />} />
            <Route path="/settings" element={<AccountSettingsPage />} />
          </Route>

          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  );
}
