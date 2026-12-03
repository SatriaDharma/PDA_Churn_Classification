import numpy as np


class LogisticRegressionManual:
    def __init__(self, C=1.0, max_iter=100, tol=1e-6):
        self.C = C
        self.max_iter = max_iter
        self.tol = tol

    @staticmethod
    def _sigmoid(z):
        return 1 / (1 + np.exp(-np.clip(z, -500, 500)))

    def _loss(self, w, Xb, y, r):
        z = Xb @ w
        return 0.5 * np.sum(r * w * w) + self.C * np.sum(np.logaddexp(0, z) - y * z)

    def fit(self, X, y):
        n, d = X.shape
        Xb = np.hstack([X, np.ones((n, 1))])
        r = np.ones(d + 1)
        r[-1] = 1e-8
        w = np.zeros(d + 1)
        J = self._loss(w, Xb, y, r)
        for _ in range(self.max_iter):
            p = self._sigmoid(Xb @ w)
            grad = r * w + self.C * Xb.T @ (p - y)
            H = np.diag(r) + self.C * (Xb.T * (p * (1 - p))) @ Xb
            langkah = np.linalg.solve(H, grad)
            t = 1.0
            while t > 1e-10:
                w_baru = w - t * langkah
                J_baru = self._loss(w_baru, Xb, y, r)
                if J_baru <= J:
                    break
                t /= 2
            selesai = abs(J - J_baru) < self.tol * max(1.0, abs(J))
            w, J = w_baru, J_baru
            if selesai:
                break
        self.coef_, self.intercept_ = w[:-1], w[-1]
        return self

    def predict_proba(self, X):
        return self._sigmoid(X @ self.coef_ + self.intercept_)
