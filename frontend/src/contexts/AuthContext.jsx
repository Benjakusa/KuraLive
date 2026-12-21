import { createContext, useContext, useState, useEffect, useRef } from 'react';
import api from '../lib/api';

const AuthContext = createContext();

export const useAuth = () => useContext(AuthContext);

export const AuthProvider = ({ children }) => {
    const [currentUser, setCurrentUser] = useState(null);
    const [userRole, setUserRole] = useState(null);
    const [loading, setLoading] = useState(true);
    const authRevision = useRef(0);

    const checkAuthStatus = async () => {
        const revision = authRevision.current;
        try {
            const data = await api.getMe();
            const user = data.user;
            if (revision !== authRevision.current) return;
            setCurrentUser({
                uid: user.id,
                email: user.email,
                name: user.name,
                role: user.role,
                status: user.status,
                station_id: user.station_id,
                permissions: user.permissions,
                submission_status: user.submission_status,
                manager_id: user.manager_id,
                force_password_reset: user.force_password_reset,
                createdAt: user.created_at,
            });
            setUserRole(user.role);
        } catch (error) {
            if (revision !== authRevision.current) return;
            setCurrentUser(null);
            setUserRole(null);
        }
        if (revision === authRevision.current) setLoading(false);
    };

    useEffect(() => {
        checkAuthStatus();
    }, []);

    const signup = async (email, password, role, name) => {
        const data = await api.signup(email, password, role, name);
        const user = data.user;
        const userObj = {
            uid: user.id,
            email: user.email,
            name: user.name,
            role: user.role,
            status: user.status,
            station_id: null,
            permissions: 'edit',
            submission_status: 'Pending',
            manager_id: null,
            force_password_reset: false,
            createdAt: user.created_at,
        };
        setCurrentUser(userObj);
        setUserRole(user.role);
        return userObj;
    };

    const login = async (email, password, expectedRole) => {
        authRevision.current += 1;
        const data = await api.login(email, password, expectedRole);
        if (data.mfa_required) return data;
        const user = data.user;
        const userObj = {
            uid: user.id,
            email: user.email,
            name: user.name,
            role: user.role,
            status: user.status,
            station_id: user.station_id,
            permissions: user.permissions,
            submission_status: user.submission_status,
            manager_id: user.manager_id,
            force_password_reset: user.force_password_reset,
            createdAt: user.created_at,
        };
        setCurrentUser(userObj);
        setUserRole(user.role);
        return userObj;
    };

    const completeAdminMfa = async (challenge, code) => {
        authRevision.current += 1;
        const data = await api.verifyAdminMfa(challenge, code);
        const user = data.user;
        const userObj = {
            uid: user.id,
            email: user.email,
            name: user.name,
            role: user.role,
            status: user.status,
            station_id: user.station_id,
            permissions: user.permissions,
            submission_status: user.submission_status,
            manager_id: user.manager_id,
            force_password_reset: user.force_password_reset,
            createdAt: user.created_at,
        };
        setCurrentUser(userObj);
        setUserRole(user.role);
        return userObj;
    };

    const googleLogin = async () => {
        throw new Error('Google login not available with self-hosted backend');
    };

    const facebookLogin = async () => {
        throw new Error('Facebook login not available with self-hosted backend');
    };

    const logout = async () => {
        authRevision.current += 1;
        try { await api.logout(); } catch (e) {}
        setCurrentUser(null);
        setUserRole(null);
    };

    const value = {
        currentUser,
        userRole,
        signup,
        login,
        completeAdminMfa,
        googleLogin,
        facebookLogin,
        logout,
        loading,
    };

    return (
        <AuthContext.Provider value={value}>
            {!loading && children}
        </AuthContext.Provider>
    );
};
